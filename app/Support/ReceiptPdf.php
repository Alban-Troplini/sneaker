<?php

namespace App\Support;

use App\Enums\PaymentMethod;
use App\Models\Printer;
use App\Models\Sale;
use App\Models\SaleLine;

/**
 * La ricevuta di una vendita. Prezzi, pagamenti e resto sono quelli salvati con
 * la vendita. Niente costi.
 */
class ReceiptPdf extends RollPdf
{
    /**
     * Servono già caricati `session.register`, `user`, `payments`,
     * `exchangedFrom` e, per le righe, `promotion`, `variant.size` e
     * `variant.product.brand`.
     */
    public function __construct(Printer $printer, Sale $sale, InvoiceCompany $company)
    {
        parent::__construct($printer);
        $this->heading($company);

        $this->center('RICEVUTA DI VENDITA', $this->bold, 11);
        $this->center('Documento non fiscale', $this->bold, 9);
        $this->rule();
        $this->pair($sale->sold_at->format('d/m/Y H:i'), $sale->session->register->name);
        $this->left('Venditore: '.$sale->user->name);
        $this->rule();

        foreach ($sale->lines->values() as $index => $line) {
            if ($line->promotion !== null) {
                $this->discountedArticle($line->variant, $line->qty, $line->list_price_cents, $line->unit_price_cents, $line->promotion->name, $index === 0);
            } else {
                $this->article($line->variant, $line->qty, $line->unit_price_cents, $index === 0);
            }
        }

        $this->rule();
        $this->pair('TOTALE', Money::format($sale->total_cents), $this->bold, 13);
        $saved = (int) $sale->lines->sum(fn (SaleLine $line) => $line->savedCents());

        if ($saved > 0) {
            $this->pair('Risparmio in promozione', Money::format($saved));
        }

        $this->rule();

        if ($sale->exchangedCents() > 0) {
            $this->pair("Coperto dal reso {$sale->exchangedFrom?->code}", Money::format($sale->exchangedCents()));
        }

        foreach ([[PaymentMethod::Cash, 'Pagato in contanti'], [PaymentMethod::Card, 'Pagato con carta']] as [$method, $label]) {
            if ($sale->paidCents($method) > 0) {
                $this->pair($label, Money::format($sale->paidCents($method)));
            }
        }

        if ($sale->cash_received_cents !== null) {
            $this->pair('Contanti ricevuti', Money::format($sale->cash_received_cents));
            $this->pair('Resto', Money::format($sale->changeCents()));
        }

        $this->rule();
        $this->qr($sale->code);
        $this->center($sale->code, $this->regular, 9);
    }
}
