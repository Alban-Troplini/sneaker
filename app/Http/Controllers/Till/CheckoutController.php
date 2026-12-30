<?php

namespace App\Http\Controllers\Till;

use App\Exceptions\InvoiceRefused;
use App\Exceptions\PrintRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invoices\CustomerRequest;
use App\Http\Requests\Invoices\RecipientRequest;
use App\Http\Requests\Till\SaleRequest;
use App\Models\Invoice;
use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\User;
use App\Services\InvoiceMailService;
use App\Services\PrintService;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use App\Support\CartOverview;
use App\Support\SaleOverview;
use App\Support\SessionTotals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Apertura, incasso e chiusura. Rispondono in JSON con la cassa aggiornata,
 * come le operazioni sul carrello.
 */
class CheckoutController extends Controller
{
    public function __construct(
        private CartOverview $overview,
        private SaleOverview $sales,
        private RegisterSessionService $sessions,
        private PrintService $prints,
        private InvoiceMailService $emails,
    ) {}

    public function open(Request $request, Register $register): JsonResponse
    {
        $data = $request->validate(...$this->amount('opening_cents', __('Scrivi il fondo iniziale in euro, da 0 a 99.999,99.')));
        $this->sessions->open($register, (int) $data['opening_cents'], $request->user());

        return response()->json(['state' => $this->overview->state($register)]);
    }

    public function close(Request $request, RegisterSession $session): JsonResponse
    {
        [$rules, $messages] = $this->amount('counted_cents', __('Scrivi i contanti contati in euro, da 0 a 99.999,99.'));
        $data = $request->validate([...$rules, 'expected_cents' => ['required', 'integer']], $messages);
        $closed = $this->sessions->close($session, (int) $data['counted_cents'], (int) $data['expected_cents'], $request->user());

        return response()->json([
            'state' => $this->overview->state($closed->register),
            'closing' => [
                ...$closed->only(['opening_cents', 'expected_cents', 'counted_cents']),
                'refunds_cents' => SessionTotals::of([$closed->id])[$closed->id]['refunds']['contanti'],
                'closed_at' => $closed->closed_at?->toIso8601String(),
                'user' => $closed->closer?->name,
            ],
        ]);
    }

    public function sell(SaleRequest $request, Register $register, SaleService $service): JsonResponse
    {
        $user = $request->user();
        $sale = $service->sell($register, $request->payment(), $user, $request->customer());
        $invoice = $sale->invoice()->first();

        // Una richiesta ripetuta non stampa e non invia di nuovo: ci ha già pensato la prima.
        $new = $sale->wasRecentlyCreated;
        $withReceipt = $invoice === null || $request->boolean('print_receipt');
        $receiptProblem = $new && $withReceipt ? $this->print($sale, $register, $user) : null;

        return response()->json([
            'state' => $this->overview->state($register),
            'sale' => $this->sales->closed($sale),
            'receipt' => $withReceipt ? $this->receipt($sale, $receiptProblem) : null,
            'invoice' => $invoice === null ? null : $this->invoice(
                $invoice,
                $new && $request->boolean('print_invoice') ? $this->print($invoice, $register, $user) : null,
                $new && $request->boolean('email_invoice') ? $this->email($invoice, $user) : null,
            ),
        ]);
    }

    /**
     * Controlla i dati del cliente prima di tornare al pagamento, e li
     * restituisce in ordine. Non salva niente.
     */
    public function customer(CustomerRequest $request): JsonResponse
    {
        return response()->json(['customer' => $request->customer()->toArray(), 'customer_name' => $request->customer()->fullName()]);
    }

    /**
     * La ristampa dalla finestra che si apre dopo l'incasso.
     */
    public function reprint(Request $request, Register $register, Sale $sale): JsonResponse
    {
        abort_unless($sale->user_id === $request->user()->id, 403);

        return response()->json([
            'receipt' => $this->receipt($sale, $this->print($sale, $register, $request->user())),
        ]);
    }

    public function reprintInvoice(Request $request, Register $register, Sale $sale): JsonResponse
    {
        abort_unless($sale->user_id === $request->user()->id, 403);
        $invoice = $sale->invoice()->firstOrFail();

        return response()->json([
            'invoice' => $this->invoice($invoice, $this->print($invoice, $register, $request->user()), null),
        ]);
    }

    public function sendInvoice(RecipientRequest $request, Register $register, Sale $sale): JsonResponse
    {
        abort_unless($sale->user_id === $request->user()->id, 403);
        $invoice = $sale->invoice()->firstOrFail();

        return response()->json([
            'invoice' => $this->invoice($invoice, null, $this->email($invoice, $request->user(), $request->recipient())),
        ]);
    }

    /**
     * La vendita è già salva: qualunque cosa succeda alla stampa, si dice e basta.
     */
    private function print(Sale|Invoice $document, Register $register, User $user): ?string
    {
        try {
            if ($document instanceof Invoice) {
                $this->prints->printInvoice($document, $register, $user);
            } else {
                $this->prints->printReceipt($document, $register, $user);
            }
        } catch (PrintRefused $refused) {
            return $refused->getMessage();
        } catch (Throwable $exception) {
            report($exception);

            return __('Il documento non è stato mandato in stampa per un errore dell\'app.');
        }

        return null;
    }

    private function email(Invoice $invoice, User $user, ?string $recipient = null): ?string
    {
        $recipient ??= $invoice->customer()->email;

        if ($recipient === null) {
            return __('Manca l\'indirizzo email del cliente.');
        }

        try {
            $this->emails->send($invoice, $recipient, $user);
        } catch (InvoiceRefused $refused) {
            return $refused->getMessage();
        } catch (Throwable $exception) {
            report($exception);

            return __('L\'email non è stata messa in coda per un errore dell\'app.');
        }

        return null;
    }

    /**
     * @return array{printer: string|null, problem: string|null}
     */
    private function receipt(Sale $sale, ?string $problem): array
    {
        $job = $this->prints->lastReceipt($sale);

        if ($job === null) {
            return ['printer' => null, 'problem' => $problem ?? __('La ricevuta non risulta mandata in stampa.')];
        }

        return [
            'printer' => $job->printer->name,
            'problem' => $problem ?? $job->error,
        ];
    }

    /**
     * Stampa ed email valgono null se non sono state chieste.
     *
     * @return array<string, mixed>
     */
    private function invoice(Invoice $invoice, ?string $printProblem, ?string $emailProblem): array
    {
        $job = $this->prints->lastInvoice($invoice);
        $email = $invoice->emails()->first();

        return [
            'id' => $invoice->id,
            'label' => $invoice->label(),
            'customer' => $invoice->customer_name,
            'email' => $invoice->customer()->email,
            'print' => $job === null && $printProblem === null ? null : [
                'printer' => $job?->printer->name,
                'problem' => $printProblem ?? $job->error,
            ],
            'sending' => $email === null && $emailProblem === null ? null : [
                'recipient' => $email?->recipient,
                'status' => $email?->status->value,
                'problem' => $emailProblem ?? $email->error,
            ],
        ];
    }

    /**
     * @return array{array<string, array<int, string>>, array<string, string>}
     */
    private function amount(string $field, string $message): array
    {
        return [
            [$field => ['required', 'integer', 'min:0', 'max:'.SaleRequest::MAX_CENTS]],
            ["{$field}.*" => $message],
        ];
    }
}
