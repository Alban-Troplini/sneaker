<?php

namespace App\Http\Controllers\Suppliers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Suppliers\SupplierRequest;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Non c'è l'eliminazione: i fornitori si disattivano.
 */
class SupplierController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('suppliers/index', [
            'suppliers' => Supplier::query()
                ->withCount('products')
                ->orderByDesc('active')
                ->orderBy('name')
                ->get(['id', 'name', 'phone', 'active']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('suppliers/form', ['supplier' => null]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        $supplier = Supplier::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Fornitore {$supplier->name} creato."]);

        return to_route('suppliers.index');
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('suppliers/form', [
            'supplier' => $supplier->only('id', 'name', 'vat_number', 'email', 'phone', 'terms', 'active'),
        ]);
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Fornitore {$supplier->name} aggiornato."]);

        return to_route('suppliers.index');
    }
}
