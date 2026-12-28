<?php

namespace App\Enums;

/**
 * Cosa stampa una stampante: da qui dipendono i formati di carta possibili.
 */
enum PrinterType: string
{
    case Labels = 'etichette';
    case Receipts = 'ricevute';
    case Invoices = 'fatture';

    /**
     * La carta a rotolo delle ricevute non ha un'altezza: la decide il testo.
     */
    public function hasHeight(): bool
    {
        return $this !== self::Receipts;
    }

    /**
     * Sotto il minimo l'etichetta non contiene più un QR leggibile.
     *
     * @return array{width: array{int, int}, height: array{int, int}} minimo e massimo in millimetri
     */
    public function limits(): array
    {
        return match ($this) {
            self::Labels => ['width' => [30, 210], 'height' => [20, 297]],
            self::Receipts => ['width' => [40, 120], 'height' => [0, 0]],
            self::Invoices => ['width' => [100, 300], 'height' => [140, 430]],
        };
    }
}
