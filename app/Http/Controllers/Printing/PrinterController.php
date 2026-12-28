<?php

namespace App\Http\Controllers\Printing;

use App\Enums\PrinterType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Printing\PrinterRequest;
use App\Models\Printer;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Non c'è l'eliminazione: le stampanti si disattivano.
 */
class PrinterController extends Controller
{
    private const FIELDS = ['id', 'name', 'type', 'paper_width_mm', 'paper_height_mm', 'system_name', 'active'];

    public function index(): Response
    {
        return Inertia::render('printers/index', [
            'printers' => Printer::query()->orderByDesc('active')->orderBy('id')->get(self::FIELDS),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('printers/form', ['printer' => null, 'types' => $this->types()]);
    }

    public function store(PrinterRequest $request): RedirectResponse
    {
        $printer = Printer::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Stampante {$printer->name} creata: il suo numero è {$printer->id}."]);

        return to_route('printers.index');
    }

    public function edit(Printer $printer): Response
    {
        return Inertia::render('printers/form', [
            'printer' => $printer->only(self::FIELDS),
            'types' => $this->types(),
        ]);
    }

    public function update(PrinterRequest $request, Printer $printer): RedirectResponse
    {
        $printer->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Stampante {$printer->name} aggiornata."]);

        return to_route('printers.index');
    }

    /**
     * @return list<array{value: string, has_height: bool}>
     */
    private function types(): array
    {
        return array_map(fn (PrinterType $type) => [
            'value' => $type->value,
            'has_height' => $type->hasHeight(),
        ], PrinterType::cases());
    }
}
