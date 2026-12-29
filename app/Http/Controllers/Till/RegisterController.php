<?php

namespace App\Http\Controllers\Till;

use App\Enums\PrinterType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Till\RegisterRequest;
use App\Models\Printer;
use App\Models\Register;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Non c'è l'eliminazione: le casse si disattivano.
 */
class RegisterController extends Controller
{
    private const FIELDS = ['id', 'name', 'receipt_printer_id', 'invoice_printer_id', 'active'];

    public function index(): Response
    {
        return Inertia::render('registers/index', [
            'registers' => Register::query()
                ->with(['receiptPrinter', 'invoicePrinter'])
                ->orderByDesc('active')
                ->orderBy('id')
                ->get()
                ->map(fn (Register $register) => [
                    ...$register->only(self::FIELDS),
                    'receipt_printer' => $register->receiptPrinter?->only(['name', 'active']),
                    'invoice_printer' => $register->invoicePrinter?->only(['name', 'active']),
                ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $register = Register::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$register->name} creata."]);

        return to_route('registers.index');
    }

    public function edit(Register $register): Response
    {
        return $this->form($register);
    }

    public function update(RegisterRequest $request, Register $register, CartService $carts): RedirectResponse
    {
        $carts->updateRegister($register, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$register->refresh()->name} aggiornata."]);

        return to_route('registers.index');
    }

    private function form(?Register $register): Response
    {
        return Inertia::render('registers/form', [
            'register' => $register?->only(self::FIELDS),
            'receipt_printers' => $this->printers(PrinterType::Receipts, $register?->receipt_printer_id),
            'invoice_printers' => $this->printers(PrinterType::Invoices, $register?->invoice_printer_id),
        ]);
    }

    /**
     * Le stampanti attive e quella già scelta, anche se è disattivata.
     *
     * @return array<int, array<string, mixed>>
     */
    private function printers(PrinterType $type, ?int $currentId): array
    {
        return Printer::query()
            ->where('type', $type)
            ->where(fn ($query) => $query->where('active', true)->orWhere('id', $currentId))
            ->orderBy('id')
            ->get(['id', 'name', 'active'])
            ->map->only(['id', 'name', 'active'])
            ->all();
    }
}
