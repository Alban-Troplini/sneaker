<?php

namespace App\Exceptions;

use App\Models\Location;
use App\Models\Variant;
use DomainException;
use Illuminate\Http\RedirectResponse;

/**
 * Dalla sede uscirebbero più pezzi di quelli che risultano. È un avviso: chi
 * registra può confermare e proseguire.
 */
class StockShortage extends DomainException
{
    /**
     * @param  array<int, int>  $taken  pezzi che escono, per id della variante
     * @param  array<int, int>  $available  pezzi che risultano, per id della variante
     */
    public function __construct(Location $location, array $taken, array $available)
    {
        $lines = Variant::query()
            ->with(['product', 'size'])
            ->whereKey(array_keys($taken))
            ->orderBy('id')
            ->get()
            ->map(fn (Variant $variant) => trans_choice(':name :color :size: in :location ne risulta :count, ne escono :taken.|:name :color :size: in :location ne risultano :count, ne escono :taken.', $available[$variant->id], [
                'name' => $variant->product->name,
                'color' => $variant->color,
                'size' => $variant->size->value,
                'location' => $location->title(),
                'taken' => $taken[$variant->id],
            ]));

        parent::__construct($lines->implode("\n"));
    }

    public function report(): bool
    {
        // Non è un guasto: non va nei log.
        return true;
    }

    public function render(): RedirectResponse
    {
        return back()->withErrors(['shortage' => $this->getMessage()]);
    }
}
