<?php

namespace App\Support;

/**
 * La media di un modello e su quanti criteri si basa: "4,2 (3 su 5)".
 */
readonly class RatingScore
{
    /**
     * @param  int  $total  la somma dei voti
     * @param  int  $votes  i criteri votati
     * @param  int  $criteria  i criteri attivi della sua categoria
     */
    public function __construct(
        public int $total,
        public int $votes,
        public int $criteria,
    ) {}

    /**
     * La media in decimi: 42 vale 4,2. Si arrotonda una volta sola, con numeri
     * interi, al decimo più vicino; il mezzo decimo va in su: 4,25 diventa 4,3.
     * Senza voti non c'è, e non è zero.
     */
    public function tenths(): ?int
    {
        return $this->votes === 0 ? null : intdiv(20 * $this->total + $this->votes, 2 * $this->votes);
    }

    /**
     * @return array{average_tenths: int|null, votes: int, criteria: int}
     */
    public function toArray(): array
    {
        return [
            'average_tenths' => $this->tenths(),
            'votes' => $this->votes,
            'criteria' => $this->criteria,
        ];
    }
}
