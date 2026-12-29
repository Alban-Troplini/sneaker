<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\Printer;
use App\Models\SaleReturn;

/**
 * La ricevuta di un reso: pezzi, valore e cosa ha pagato o ricevuto il cliente.
 * Niente QR: per un altro reso si legge quello della vendita. Niente costi.
 */
class ReturnReceiptPdf extends RollPdf
{
    /**
     * Servono già caricati `session.register`, `user`, `sale`, `payments`,
     * `exchangeSale.payments`, `creditNote` e, per le righe,
     * `saleLine.variant.size` e `saleLine.variant.product.brand`.
     */
    public function __construct(Printer $printer, SaleReturn $return, InvoiceCompany $company)
    {
        parent::__construct($printer);
        $this->heading($company);

        $this->center('RICEVUTA DI RESO', $this->bold, 11);
        $this->center('Documento non fiscale', $this->bold, 9);
        $this->rule();
        $this->pair($return->returned_at->format('d/m/Y H:i'), $return->session->register->name);
        $this->left("Operatore: {$return->user->name}");
        $this->left("Reso {$return->code}", $this->bold);
        $this->left("Vendita {$return->sale->code} del {$return->sale->sold_at->format('d/m/Y')}");

        if ($return->creditNote !== null) {
            $this->left($return->creditNote->title());
        }

        $this->rule();

        foreach ($return->lines->values() as $index => $line) {
            $this->article($line->saleLine->variant, $line->qty, $line->unit_price_cents, $index === 0);
            $this->left("Motivo: {$line->reason->value}");
        }

        $this->rule();
        $this->pair('TOTALE RESO', Money::format($return->total_cents), $this->bold, 13);
        $this->rule();

        $new = $return->exchangeSale;

        if ($new !== null) {
            $this->pair("Nuova vendita {$new->code}", Money::format($new->total_cents));

            foreach ([[PaymentMethod::Cash, 'Differenza pagata in contanti'], [PaymentMethod::Card, 'Differenza pagata con carta']] as [$method, $label]) {
                if ($new->paidCents($method) > 0) {
                    $this->pair($label, Money::format($new->paidCents($method)));
                }
            }

            if ($return->differenceCents() === 0) {
                $this->pair('Differenza', Money::format(0));
            }
        }

        foreach ([[PaymentMethod::Cash, 'Rimborsato in contanti'], [PaymentMethod::Card, 'Rimborsato su carta']] as [$method, $label]) {
            if ($return->refundedCents($method) > 0) {
                $this->pair($label, Money::format($return->refundedCents($method)));
            }
        }
    }
}
