<?php

namespace App\Models;

use App\Enums\PrinterType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una stampante del negozio. Il suo `id` apre il nome dei file che stampa, e
 * il servizio esterno la riconosce da lì: per questo non si elimina, si
 * disattiva, e il tipo non cambia più.
 *
 * @property int $id
 * @property string $name
 * @property PrinterType $type
 * @property int $paper_width_mm
 * @property int|null $paper_height_mm vuota per la carta a rotolo delle ricevute
 * @property string|null $system_name modello, o nome della stampante in Windows
 * @property bool $active
 */
#[Fillable(['name', 'type', 'paper_width_mm', 'paper_height_mm', 'system_name', 'active'])]
class Printer extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PrinterType::class,
            'paper_width_mm' => 'integer',
            'paper_height_mm' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<PrintJob, $this>
     */
    public function jobs(): HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    /**
     * Le stampanti che si possono scegliere per un tipo di documento.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function usable(Builder $query, PrinterType $type): void
    {
        $query->where('type', $type)->where('active', true);
    }
}
