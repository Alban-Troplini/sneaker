<?php

namespace App\Models;

use App\Enums\LocationType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Dove sta la merce. Le tre sedi di base le crea la migrazione.
 *
 * @property int $id
 * @property string $name solo nel database: nelle pagine va `title()`, che si traduce
 * @property LocationType $type
 */
#[Fillable(['name', 'type'])]
class Location extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LocationType::class,
        ];
    }

    public static function ofType(LocationType $type): self
    {
        return self::query()->where('type', $type)->firstOrFail();
    }

    /** Il nome della sede nella lingua di chi guarda. */
    public function title(): string
    {
        return match ($this->type) {
            LocationType::Shop => __('Negozio'),
            LocationType::Warehouse => __('Magazzino'),
            LocationType::Defective => __('Difettosi'),
        };
    }

    /**
     * Le sedi in cui può arrivare la merce di un fornitore.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function receivable(Builder $query): void
    {
        $query->whereNot('type', LocationType::Defective);
    }
}
