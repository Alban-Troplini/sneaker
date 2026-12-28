<?php

namespace App\Http\Controllers\Suppliers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Suppliers\ProductSuppliersRequest;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * I fornitori di un prodotto, con il confronto dei costi.
 */
class ProductSupplierController extends Controller
{
    public function edit(Product $product): Response
    {
        return Inertia::render('products/suppliers', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand->name,
                'vat_rate' => $product->vat_rate,
            ],
            'offers' => $this->offers($product),
            'suppliers' => Supplier::query()->selectableFor($product)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(ProductSuppliersRequest $request, Product $product): RedirectResponse
    {
        DB::transaction(fn () => $product->suppliers()->sync($request->conditions()));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Fornitori di {$product->name} salvati."]);

        return to_route('products.suppliers.edit', $product);
    }

    /**
     * Dal costo più basso al più alto; in fondo chi non ha un costo e chi è disattivato.
     * La differenza si calcola solo tra fornitori attivi, gli unici da cui si può comprare.
     *
     * @return array<int, array<string, mixed>>
     */
    private function offers(Product $product): array
    {
        $suppliers = $product->suppliers()->get();
        $lowest = $suppliers
            ->where('active', true)
            ->whereNotNull('pivot.last_cost_cents')
            ->min('pivot.last_cost_cents');

        return $suppliers
            ->sortBy(fn (Supplier $supplier) => [
                ! $supplier->active,
                $supplier->pivot->last_cost_cents ?? PHP_INT_MAX,
                mb_strtolower($supplier->name),
            ])
            ->map(fn (Supplier $supplier) => [
                'supplier_id' => $supplier->id,
                'name' => $supplier->name,
                'active' => $supplier->active,
                'supplier_code' => $supplier->pivot->supplier_code,
                'last_cost_cents' => $supplier->pivot->last_cost_cents,
                'difference_cents' => $supplier->active && $supplier->pivot->last_cost_cents !== null
                    ? $supplier->pivot->last_cost_cents - $lowest
                    : null,
                'lead_days' => $supplier->pivot->lead_days,
                'min_qty' => $supplier->pivot->min_qty,
            ])
            ->values()
            ->all();
    }
}
