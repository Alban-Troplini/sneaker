<?php

namespace App\Support\Reports;

/**
 * Ricavo, costo e margine senza IVA, già tolti i resi. Solo per chi ha
 * `costs.view`.
 *
 * Sono sempre somme di centesimi interi: ogni pezzo si arrotonda una volta sola,
 * al momento di leggerlo. Per questo le righe danno sempre il totale, comunque
 * si dividano, e un pezzo reso toglie esattamente ciò che aveva aggiunto.
 *
 * I pezzi con costo non conosciuto stanno a parte: contano nell'incasso, mai nel
 * margine.
 */
readonly class MarginFigures
{
    public function __construct(
        public int $pieces = 0,
        /** Incasso netto, IVA inclusa. */
        public int $grossCents = 0,
        /** Ricavo senza IVA dei soli pezzi con il costo conosciuto. */
        public int $revenueCents = 0,
        public int $costCents = 0,
        public int $unknownPieces = 0,
        /** IVA inclusa, come l'incasso di cui fa parte. */
        public int $unknownCents = 0,
    ) {}

    public function plus(self $other, int $sign = 1): self
    {
        return new self(
            $this->pieces + $sign * $other->pieces,
            $this->grossCents + $sign * $other->grossCents,
            $this->revenueCents + $sign * $other->revenueCents,
            $this->costCents + $sign * $other->costCents,
            $this->unknownPieces + $sign * $other->unknownPieces,
            $this->unknownCents + $sign * $other->unknownCents,
        );
    }

    /** Vuoto se ci sono solo pezzi senza costo: non è un margine di zero. */
    public function marginCents(): ?int
    {
        $onlyUnknown = $this->revenueCents === 0 && $this->costCents === 0 && $this->hasUnknown();

        return $onlyUnknown ? null : $this->revenueCents - $this->costCents;
    }

    /** Falso anche quando ciò che era stato venduto senza costo è tornato tutto. */
    private function hasUnknown(): bool
    {
        return $this->unknownPieces !== 0 || $this->unknownCents !== 0;
    }

    /** Il margine sul ricavo, in decimi di punto. Senza un ricavo positivo una percentuale non vuol dire niente. */
    public function marginTenths(): ?int
    {
        return $this->revenueCents <= 0 ? null : (int) round(($this->revenueCents - $this->costCents) * 1000 / $this->revenueCents);
    }

    /**
     * @return array<string, int|null>
     */
    public function toArray(): array
    {
        return [
            'pieces' => $this->pieces,
            'gross_cents' => $this->grossCents,
            'revenue_cents' => $this->revenueCents,
            'cost_cents' => $this->costCents,
            'margin_cents' => $this->marginCents(),
            'margin_tenths' => $this->marginTenths(),
            'unknown_pieces' => $this->unknownPieces,
            'unknown_cents' => $this->unknownCents,
        ];
    }
}
