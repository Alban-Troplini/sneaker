<?php

namespace App\Http\Controllers\Invoices;

use App\Exceptions\InvoiceRefused;
use App\Exceptions\PrintRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invoices\CustomerRequest;
use App\Models\Sale;
use App\Services\InvoiceMailService;
use App\Services\InvoiceService;
use App\Services\PrintService;
use App\Services\ShopMailService;
use App\Support\SaleAccess;
use App\Support\ShopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La fattura di una vendita già chiusa con la ricevuta, nello stesso giorno.
 */
class SaleInvoiceController extends Controller
{
    public function __construct(private SaleAccess $access) {}

    public function create(Request $request, Sale $sale, ShopSettings $settings, ShopMailService $mail): Response|RedirectResponse
    {
        abort_unless($this->access->canSee($request, $sale), 403);

        if ($sale->invoice !== null || ! $sale->sold_at->isToday() || $sale->returns()->exists()) {
            return to_route('sales.show', $sale);
        }

        return Inertia::render('sales/invoice', [
            'sale' => [
                'id' => $sale->id,
                'code' => $sale->code,
                'sold_at' => $sale->sold_at->toIso8601String(),
                'total_cents' => $sale->total_cents,
            ],
            'invoicing' => ['missing' => $settings->company()->missing(), 'mail_ready' => $mail->isReady()],
        ]);
    }

    public function store(CustomerRequest $request, Sale $sale, InvoiceService $invoices, PrintService $prints, InvoiceMailService $emails): RedirectResponse
    {
        abort_unless($this->access->canSee($request, $sale), 403);

        $customer = $request->customer();
        $invoice = $invoices->issueLater($sale, $customer, $request->user());
        $problems = [];

        // Un doppio clic trova la fattura già fatta: stampa ed email sono già partite.
        if ($invoice->wasRecentlyCreated && $request->boolean('print_invoice')) {
            try {
                $problems[] = $prints->printInvoice($invoice, $this->access->register($request, $sale), $request->user())->error;
            } catch (PrintRefused $refused) {
                $problems[] = $refused->getMessage();
            }
        }

        if ($invoice->wasRecentlyCreated && $request->boolean('email_invoice') && $customer->email !== null) {
            try {
                $emails->send($invoice, $customer->email, $request->user());
            } catch (InvoiceRefused $refused) {
                $problems[] = $refused->getMessage();
            }
        }

        $problems = array_filter($problems);

        Inertia::flash('toast', $problems === []
            ? ['type' => 'success', 'message' => "Fattura {$invoice->label()} emessa."]
            : ['type' => 'warning', 'message' => "Fattura {$invoice->label()} emessa, ma: ".implode(' ', $problems)]);

        return to_route('sales.show', $sale);
    }
}
