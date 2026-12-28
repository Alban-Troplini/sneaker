<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\SizeSystemRequest;
use App\Models\SizeSystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SizeSystemController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('size-systems/index', [
            'sizeSystems' => SizeSystem::query()
                ->with('sizes')
                ->withCount('categories')
                ->orderBy('name')
                ->get()
                ->map(fn (SizeSystem $system) => [
                    ...$this->present($system),
                    'categories_count' => $system->categories_count,
                ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('size-systems/form', ['sizeSystem' => null]);
    }

    public function store(SizeSystemRequest $request): RedirectResponse
    {
        return $this->save($request, new SizeSystem, 'create');
    }

    public function edit(SizeSystem $sizeSystem): Response
    {
        return Inertia::render('size-systems/form', ['sizeSystem' => $this->present($sizeSystem)]);
    }

    public function update(SizeSystemRequest $request, SizeSystem $sizeSystem): RedirectResponse
    {
        return $this->save($request, $sizeSystem, 'aggiornate');
    }

    public function destroy(SizeSystem $sizeSystem): RedirectResponse
    {
        if ($sizeSystem->categories()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => "Le taglie {$sizeSystem->name} sono usate da una categoria e non si possono eliminare."]);

            return back();
        }

        $sizeSystem->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Taglie {$sizeSystem->name} eliminate."]);

        return to_route('size-systems.index');
    }

    private function save(SizeSystemRequest $request, SizeSystem $sizeSystem, string $done): RedirectResponse
    {
        DB::transaction(function () use ($request, $sizeSystem): void {
            $sizeSystem->fill(['name' => $request->validated('name')])->save();
            $sizeSystem->syncSizes($request->sizes());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Taglie {$sizeSystem->name} {$done}."]);

        return to_route('size-systems.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SizeSystem $sizeSystem): array
    {
        return [
            'id' => $sizeSystem->id,
            'name' => $sizeSystem->name,
            'sizes' => $sizeSystem->sizes->pluck('value'),
        ];
    }
}
