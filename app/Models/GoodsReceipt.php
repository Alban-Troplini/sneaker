<?php

namespace App\Models;

use App\Enums\ReceiptStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Un arrivo di merce da un fornitore. Si crea, si cambia e si conferma con
 * GoodsReceiptService; da confermato non cambia più, quindi `updated_at` è il
 * momento della conferma.
 *
 * @property int $id
 * @property int $supplier_id
 * @property int $location_id
 * @property string|null $document_no
 * @property CarbonImmutable $received_at
 * @property ReceiptStatus $status
 * @property int $user_id
 * @property CarbonImmutable $updated_at
 * @property-read Supplier $supplier
 * @property-read Location $location
 * @property-read User $user
 * @property-read Collection<int, GoodsReceiptLine> $lines
 */
#[Fillable(['supplier_id', 'location_id', 'document_no', 'received_at'])]
class GoodsReceipt extends Model
{
    protected static function booted(): void
    {
        $refuse = function (GoodsReceipt $receipt): void {
            if ($receipt->getOriginal('status') === ReceiptStatus::Confirmed) {
                throw new LogicException('Un carico confermato non si modifica e non si cancella.');
            }
        };

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'supplier_id' => 'integer',
            'location_id' => 'integer',
            'received_at' => 'immutable_date',
            'status' => ReceiptStatus::class,
            'user_id' => 'integer',
        ];
    }

    public function isConfirmed(): bool
    {
        return $this->status === ReceiptStatus::Confirmed;
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<GoodsReceiptLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class);
    }
}
