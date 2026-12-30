<?php

namespace App\Support\Reports;

use App\Enums\PaymentMethod;

/**
 * I numeri di un periodo, di un giorno, di un venditore o di una cassa: sono
 * sempre gli stessi, e si sommano.
 *
 * "Venduto" e "reso" sono il valore dei pezzi; "incassato" e "rimborsato" il
 * denaro. In un cambio la parte pagata con i pezzi resi è venduta e resa, ma non
 * incassata né rimborsata. L'incasso netto è uguale nei due modi.
 */
readonly class Figures
{
    /**
     * @param  int  $sales  tutte le vendite, cambi compresi
     * @param  int  $exchanges  quante sono nate da un cambio
     * @param  int  $receiptCents  valore delle sole vendite che contano come scontrino
     * @param  int  $receiptPieces  i loro pezzi
     * @param  int  $exchangedCents  la parte delle vendite pagata con pezzi resi
     * @param  int  $returnedAsPaymentCents  la stessa parte, vista dai resi
     * @param  array{contanti: int, carta: int}  $taken  denaro incassato
     * @param  array{contanti: int, carta: int}  $refunded  denaro rimborsato, come numero positivo
     */
    public function __construct(
        public int $sales = 0,
        public int $exchanges = 0,
        public int $soldCents = 0,
        public int $receiptCents = 0,
        public int $receiptPieces = 0,
        public int $returns = 0,
        public int $returnedCents = 0,
        public int $exchangedCents = 0,
        public int $returnedAsPaymentCents = 0,
        public array $taken = ['contanti' => 0, 'carta' => 0],
        public array $refunded = ['contanti' => 0, 'carta' => 0],
    ) {}

    /** @param  iterable<self>  $all */
    public static function sum(iterable $all): self
    {
        $total = new self;

        foreach ($all as $figures) {
            $total = $total->plus($figures);
        }

        return $total;
    }

    public function plus(self $other): self
    {
        return new self(
            $this->sales + $other->sales,
            $this->exchanges + $other->exchanges,
            $this->soldCents + $other->soldCents,
            $this->receiptCents + $other->receiptCents,
            $this->receiptPieces + $other->receiptPieces,
            $this->returns + $other->returns,
            $this->returnedCents + $other->returnedCents,
            $this->exchangedCents + $other->exchangedCents,
            $this->returnedAsPaymentCents + $other->returnedAsPaymentCents,
            ['contanti' => $this->taken['contanti'] + $other->taken['contanti'], 'carta' => $this->taken['carta'] + $other->taken['carta']],
            ['contanti' => $this->refunded['contanti'] + $other->refunded['contanti'], 'carta' => $this->refunded['carta'] + $other->refunded['carta']],
        );
    }

    /** L'incasso netto: vendite meno resi. */
    public function netCents(): int
    {
        return $this->soldCents - $this->returnedCents;
    }

    public function takenCents(): int
    {
        return array_sum($this->taken);
    }

    public function refundedCents(): int
    {
        return array_sum($this->refunded);
    }

    /** Contanti o carta, al netto dei rimborsi. */
    public function methodCents(PaymentMethod $method): int
    {
        return $this->taken[$method->value] - $this->refunded[$method->value];
    }

    /** La nuova vendita di un cambio non è un cliente in più: non conta. */
    public function receipts(): int
    {
        return $this->sales - $this->exchanges;
    }

    /** Al centesimo più vicino. Senza scontrini non c'è, e non è zero. */
    public function averageReceiptCents(): ?int
    {
        $receipts = $this->receipts();

        return $receipts === 0 ? null : intdiv(2 * $this->receiptCents + $receipts, 2 * $receipts);
    }

    /** In decimi: 14 vale 1,4 pezzi. */
    public function piecesPerReceiptTenths(): ?int
    {
        $receipts = $this->receipts();

        return $receipts === 0 ? null : intdiv(20 * $this->receiptPieces + $receipts, 2 * $receipts);
    }

    /**
     * Senza denaro: per metodo di pagamento i numeri hanno senso solo per una
     * cassa, non per un venditore. Un cambio può essere di due persone.
     *
     * @return array<string, int|null>
     */
    public function toArray(): array
    {
        return [
            'net_cents' => $this->netCents(),
            'sales' => $this->sales,
            'exchanges' => $this->exchanges,
            'sold_cents' => $this->soldCents,
            'returns' => $this->returns,
            'returned_cents' => $this->returnedCents,
            'receipts' => $this->receipts(),
            'average_receipt_cents' => $this->averageReceiptCents(),
            'pieces_per_receipt_tenths' => $this->piecesPerReceiptTenths(),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function money(): array
    {
        return [
            'taken_cents' => $this->takenCents(),
            'refunded_cents' => $this->refundedCents(),
            'cash_cents' => $this->methodCents(PaymentMethod::Cash),
            'card_cents' => $this->methodCents(PaymentMethod::Card),
            'exchanged_cents' => $this->exchangedCents,
        ];
    }
}
