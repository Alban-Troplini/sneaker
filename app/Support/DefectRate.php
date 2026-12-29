<?php

namespace App\Support;

/**
 * Quanti pezzi venduti sono tornati per un difetto: "4% (2 su 50)".
 */
readonly class DefectRate
{
    /**
     * Sotto questi pezzi venduti la percentuale dice poco: un solo reso in più la
     * sposta di oltre 5 punti.
     */
    public const RELIABLE_FROM = 20;

    public function __construct(
        public int $sold,
        public int $defective,
    ) {}

    /**
     * La percentuale in decimi: 33 vale 3,3%. Al decimo più vicino, con il mezzo
     * in su. Senza vendite non c'è, e non è zero.
     */
    public function tenths(): ?int
    {
        return $this->sold === 0 ? null : intdiv(2000 * $this->defective + $this->sold, 2 * $this->sold);
    }

    public function isReliable(): bool
    {
        return $this->sold >= self::RELIABLE_FROM;
    }

    /**
     * @return array{percent_tenths: int|null, sold: int, defective: int, reliable: bool}
     */
    public function toArray(): array
    {
        return [
            'percent_tenths' => $this->tenths(),
            'sold' => $this->sold,
            'defective' => $this->defective,
            'reliable' => $this->isReliable(),
        ];
    }
}
