<?php

namespace App\Http\Controllers\Till;

use App\Exceptions\PrintRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Till\SaleRequest;
use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\User;
use App\Services\PrintService;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use App\Support\CartOverview;
use App\Support\SaleOverview;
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
    ) {}

    public function open(Request $request, Register $register): JsonResponse
    {
        $data = $request->validate(...$this->amount('opening_cents', 'il fondo iniziale'));
        $this->sessions->open($register, (int) $data['opening_cents'], $request->user());

        return response()->json(['state' => $this->overview->state($register)]);
    }

    public function close(Request $request, RegisterSession $session): JsonResponse
    {
        [$rules, $messages] = $this->amount('counted_cents', 'i contanti contati');
        $data = $request->validate([...$rules, 'expected_cents' => ['required', 'integer']], $messages);
        $closed = $this->sessions->close($session, (int) $data['counted_cents'], (int) $data['expected_cents'], $request->user());

        return response()->json([
            'state' => $this->overview->state($closed->register),
            'closing' => [
                ...$closed->only(['opening_cents', 'expected_cents', 'counted_cents']),
                'closed_at' => $closed->closed_at?->toIso8601String(),
                'user' => $closed->closer?->name,
            ],
        ]);
    }

    public function sell(SaleRequest $request, Register $register, SaleService $service): JsonResponse
    {
        $sale = $service->sell($register, $request->payment(), $request->user());

        // Una richiesta ripetuta non stampa di nuovo: ci ha già pensato la prima.
        $problem = $sale->wasRecentlyCreated ? $this->print($sale, $register, $request->user()) : null;

        return response()->json([
            'state' => $this->overview->state($register),
            'sale' => $this->sales->closed($sale),
            'receipt' => $this->receipt($sale, $problem),
        ]);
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

    /**
     * La vendita è già salva: qualunque cosa succeda alla stampa, si dice e basta.
     */
    private function print(Sale $sale, Register $register, User $user): ?string
    {
        try {
            $this->prints->printReceipt($sale, $register, $user);
        } catch (PrintRefused $refused) {
            return $refused->getMessage();
        } catch (Throwable $exception) {
            report($exception);

            return 'La ricevuta non è stata creata per un errore dell\'app.';
        }

        return null;
    }

    /**
     * @return array{printer: string|null, problem: string|null}
     */
    private function receipt(Sale $sale, ?string $problem): array
    {
        $job = $this->prints->lastReceipt($sale);

        return [
            'printer' => $job?->printer->name,
            'problem' => $problem ?? ($job === null ? 'La ricevuta non risulta mandata in stampa.' : $job->error),
        ];
    }

    /**
     * @return array{array<string, array<int, string>>, array<string, string>}
     */
    private function amount(string $field, string $name): array
    {
        return [
            [$field => ['required', 'integer', 'min:0', 'max:'.SaleRequest::MAX_CENTS]],
            ["{$field}.*" => "Scrivi {$name} in euro, da 0 a 99.999,99."],
        ];
    }
}
