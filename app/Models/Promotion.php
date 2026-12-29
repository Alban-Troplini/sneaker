<?php

namespace App\Models;

use App\Casts\ShopMoment;
use App\Enums\PromotionStatus;
use App\Enums\PromotionType;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uno sconto con un inizio e una fine. La scrive solo PromotionService.
 *
 * @property int $id
 * @property string $name
 * @property PromotionType $type
 * @property int $value percentuale da 1 a 99 oppure centesimi, secondo il tipo
 * @property CarbonImmutable $starts_at compreso
 * @property CarbonImmutable $ends_at escluso: da qui vale di nuovo il prezzo pieno
 * @property bool $active
 * @property CarbonImmutable|null $stopped_at se è stata fermata a mano
 * @property int $user_id
 * @property-read Collection<int, PromotionItem> $items
 * @property-read User $user
 */
class Promotion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PromotionType::class,
            'value' => 'integer',
            'starts_at' => ShopMoment::class,
            'ends_at' => ShopMoment::class,
            'active' => 'boolean',
            'stopped_at' => ShopMoment::class,
            'user_id' => 'integer',
        ];
    }

    /**
     * Il prezzo scontato, mai più alto di quello di partenza.
     *
     * La percentuale si calcola in centesimi interi e si arrotonda una volta
     * sola, sul prezzo di un pezzo: al centesimo più vicino e, se è a metà, a
     * quello sopra. Non scende mai sotto un centesimo.
     */
    public function discounted(int $listCents): int
    {
        $cents = $this->type === PromotionType::Percent
            ? max(1, intdiv($listCents * (100 - $this->value) + 50, 100))
            : $this->value;

        return min($listCents, $cents);
    }

    public function status(?CarbonInterface $now = null): PromotionStatus
    {
        $now ??= now();

        return match (true) {
            ! $this->active => PromotionStatus::Inactive,
            $this->ends_at->lte($now) => PromotionStatus::Ended,
            $this->starts_at->lte($now) => PromotionStatus::Running,
            default => PromotionStatus::Planned,
        };
    }

    /**
     * Per esempio "−20%" oppure "49,90 €".
     */
    public function discount(): string
    {
        return $this->type === PromotionType::Percent ? "−{$this->value}%" : Money::format($this->value);
    }

    /**
     * @return HasMany<PromotionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PromotionItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
