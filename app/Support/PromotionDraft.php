<?php

namespace App\Support;

use App\Enums\PromotionType;
use App\Models\Promotion;
use Carbon\CarbonImmutable;

/**
 * Una promozione come l'ha scritta l'amministratore, già controllata nella forma.
 */
readonly class PromotionDraft
{
    /**
     * @param  int  $value  percentuale o centesimi, secondo il tipo
     * @param  array<int, int>  $productIds
     * @param  array<int, int>  $categoryIds
     */
    public function __construct(
        public string $name,
        public PromotionType $type,
        public int $value,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public bool $active,
        public array $productIds,
        public array $categoryIds,
    ) {}

    /**
     * Una promozione attiva non comincia mai nel passato: se l'ora scelta è già
     * passata, comincia adesso.
     */
    public function fill(Promotion $promotion, CarbonImmutable $now): Promotion
    {
        return $promotion->forceFill([
            'name' => $this->name,
            'type' => $this->type,
            'value' => $this->value,
            'starts_at' => $this->active ? $this->startsAt->max($now->startOfSecond()) : $this->startsAt,
            'ends_at' => $this->endsAt,
            'active' => $this->active,
        ]);
    }
}
