<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\BrandRequest;
use App\Models\Brand;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class BrandController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('brands/index', [
            'brands' => Brand::query()->withCount('products')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('brands/form', ['brand' => null]);
    }

    public function store(BrandRequest $request): RedirectResponse
    {
        $brand = Brand::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Marca {$brand->name} creata."]);

        return to_route('brands.index');
    }

    public function edit(Brand $brand): Response
    {
        return Inertia::render('brands/form', ['brand' => $brand->only('id', 'name')]);
    }

    public function update(BrandRequest $request, Brand $brand): RedirectResponse
    {
        $brand->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Marca {$brand->name} aggiornata."]);

        return to_route('brands.index');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        if ($brand->products()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => "La marca {$brand->name} ha dei prodotti e non si può eliminare."]);

            return back();
        }

        $brand->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Marca {$brand->name} eliminata."]);

        return to_route('brands.index');
    }
}
