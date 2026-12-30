<?php

namespace App\Http\Controllers\Till;

use App\Enums\LocationType;
use App\Enums\Permission;
use App\Enums\PrintStatus;
use App\Exceptions\CartRefused;
use App\Exceptions\InvoiceRefused;
use App\Exceptions\PrintRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Till\ReturnRequest;
use App\Models\Location;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\Register;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockLevel;
use App\Models\User;
use App\Models\Variant;
use App\Services\InvoiceMailService;
use App\Services\PricingService;
use App\Services\PrintService;
use App\Services\RegisterSessionService;
use App\Services\ReturnService;
use App\Services\ShopMailService;
use App\Support\PageLinks;
use App\Support\ReturnOverview;
use App\Support\SaleAccess;
use App\Support\ScanCode;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Resi e cambi. Si aprono da qualunque vendita; dopo, ognuno vede quelli che ha
 * registrato e l'amministratore quelli di tutti. Niente costi e fornitori.
 */
class ReturnController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private ReturnOverview $overview, private PrintService $prints, private SaleAccess $access) {}

    public function index(Request $request): Response
    {
        $all = $this->access->seesAll($request);

        $returns = SaleReturn::query()
            ->with(ReturnOverview::RELATIONS)
            ->withSum('lines as pieces', 'qty')
            ->when(! $all, fn ($query) => $query->where('user_id', $request->user()->id))
            ->orderByDesc('returned_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return Inertia::render('returns/index', [
            'returns' => array_map(fn (SaleReturn $return) => [
                ...$this->overview->summary($return),
                'pieces' => (int) $return->getAttribute('pieces'),
            ], $returns->items()),
            'pagination' => PageLinks::from($returns),
            'all' => $all,
            // L'amministratore entrato con il PIN vede solo i propri, finché non dà la password.
            'locked' => ! $all && $this->access->maySeeAll($request),
        ]);
    }

    /**
     * Passa dalla conferma della password e torna all'elenco, ora completo.
     */
    public function unlock(): RedirectResponse
    {
        return to_route('returns.index');
    }

    /**
     * Prima si cerca la vendita, poi si scelgono i pezzi: è la stessa pagina.
     */
    public function create(Request $request, RegisterSessionService $sessions, ShopMailService $mail): Response
    {
        $text = $request->string('vendita')->trim()->limit(100, '')->toString();
        [$sale, $problem] = $text === '' ? [null, null] : $this->find($text);
        $register = Register::query()->where('active', true)->find((int) $request->cookie(TillController::COOKIE));
        $session = $register === null ? null : $sessions->current($register);

        return Inertia::render('returns/create', [
            'search' => $text,
            'problem' => $problem,
            'sale' => $sale === null ? null : $this->overview->returnable($sale),
            'register' => $register?->only(['id', 'name']),
            // I contanti nel cassetto; vuoto se la cassa è chiusa.
            'drawer_cents' => $session === null ? null : $sessions->expectedCents($session),
            'shop_id' => Location::ofType(LocationType::Shop)->id,
            'mail_ready' => $mail->isReady(),
        ]);
    }

    /**
     * Un nuovo articolo per il cambio, letto dal lettore o scelto dall'elenco, con
     * il prezzo di adesso.
     */
    public function item(Request $request, PricingService $pricing): JsonResponse
    {
        $data = $request->validate(['codice' => ['bail', 'required', 'string', 'max:100']]);
        $text = trim($data['codice']);
        $code = ScanCode::normalize($text);

        // Come in cassa: "V8" vale prima come nome, se quel nome c'è.
        if ($code === null || (strtoupper($text) !== $code && Product::query()->sellable()->search($text)->exists())) {
            return response()->json(['search' => $text]);
        }

        if (ScanCode::isSale($code)) {
            throw new CartRefused(__(':code è il codice di una vendita: qui servono i nuovi articoli.', ['code' => $code]));
        }

        $variant = Variant::query()->with(['size', 'product.brand'])->where('qr_code', $code)->first()
            ?? throw new CartRefused(__('Nessun articolo con il codice :code.', ['code' => $code]));
        $label = $variant->label();

        if (! $variant->active || ! $variant->product->active) {
            throw new CartRefused(__(':name :color :size è disattivato: non si può vendere.', ['name' => $label['name'], 'color' => $label['color'], 'size' => $label['size']]));
        }

        return response()->json(['item' => [
            'variant_id' => $variant->id,
            'code' => $variant->qr_code,
            ...$label,
            ...$pricing->quote($variant)->toArray(),
            'in_shop' => (int) StockLevel::query()
                ->where('variant_id', $variant->id)
                ->where('location_id', Location::ofType(LocationType::Shop)->id)
                ->value('qty'),
        ]]);
    }

    public function store(ReturnRequest $request, Register $register, ReturnService $service, InvoiceMailService $emails): JsonResponse
    {
        $user = $request->user();
        $sale = Sale::query()->findOrFail($request->integer('sale_id'));
        $return = $service->register($register, $sale, $request->draft(), $user);

        // Una richiesta ripetuta non stampa e non invia di nuovo: ci ha già pensato la prima.
        $problems = $return->wasRecentlyCreated ? $this->deliver($return, $register, $user, $request, $emails) : [];

        Inertia::flash('toast', $problems === []
            ? ['type' => 'success', 'message' => __('Reso :code registrato.', ['code' => $return->code])]
            : ['type' => 'warning', 'message' => __('Reso :code registrato, ma: :problems', ['code' => $return->code, 'problems' => implode(' ', $problems)])]);

        return response()->json(['id' => $return->id, 'url' => route('returns.show', $return)]);
    }

    public function show(Request $request, SaleReturn $return, ShopMailService $mail): Response|RedirectResponse
    {
        if (! $this->access->canSeeReturn($request, $return)) {
            abort_unless($this->access->maySeeAll($request) && $request->user()->password !== null, 403);

            return redirect()->guest(route('password.confirm'));
        }

        return Inertia::render('returns/show', [
            'record' => $this->overview->detail($return),
            // La vendita di un altro si può rendere, non aprire.
            'can_open_sale' => $this->access->canSee($request, $return->sale),
            'can_open_exchange' => $return->exchangeSale !== null && $this->access->canSee($request, $return->exchangeSale),
            'can_open_note' => $this->access->seesAll($request),
            'can_invoice_exchange' => $return->creditNote !== null
                && $return->exchangeSale !== null
                && $return->exchangeSale->sold_at->isToday()
                && $return->exchangeSale->invoice()->doesntExist()
                && $return->exchangeSale->returns()->doesntExist(),
            'mail_ready' => $mail->isReady(),
        ]);
    }

    /**
     * Stampa sulla cassa di questo dispositivo; se non ne ha una, su quella del reso.
     */
    public function reprint(Request $request, SaleReturn $return): RedirectResponse
    {
        abort_unless($this->access->canSeeReturn($request, $return), 403);

        $register = $this->access->register($request, $return);

        try {
            $job = $this->prints->printReturn($return, $register, $request->user());
            $problem = $job->status === PrintStatus::Failed ? $job->error : null;
        } catch (PrintRefused $refused) {
            $problem = $refused->getMessage();
        }

        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => __('Ricevuta mandata alla stampante :printer.', ['printer' => $job->printer()->value('name')])]
            : ['type' => 'error', 'message' => __('Ricevuta non stampata. :problem', ['problem' => $problem])]);

        return to_route('returns.show', $return);
    }

    /**
     * @return array{Sale|null, string|null} la vendita oppure perché non si trova
     */
    private function find(string $text): array
    {
        $code = ScanCode::normalize($text, ScanCode::SALE);

        if ($code === null) {
            return [null, __('":text" non è un numero di vendita. Leggi il QR della ricevuta o scrivi il numero, per esempio S00000451.', ['text' => $text])];
        }

        if (! ScanCode::isSale($code)) {
            return [null, __(':code è il codice di un articolo: leggi il QR della ricevuta di vendita.', ['code' => $code])];
        }

        $sale = Sale::query()->where('code', $code)->first();

        return $sale === null
            ? [null, __('Nessuna vendita con il codice :code. Controlla il numero sulla ricevuta.', ['code' => $code])]
            : [$sale, null];
    }

    /**
     * Stampe ed email dopo il salvataggio: qualunque cosa succeda, il reso resta.
     *
     * @return list<string> cosa non è riuscito
     */
    private function deliver(SaleReturn $return, Register $register, User $user, ReturnRequest $request, InvoiceMailService $emails): array
    {
        $problems = [$this->attempt(fn () => $this->prints->printReturn($return, $register, $user), fn (string $reason) => __('ricevuta di reso non stampata. :reason', ['reason' => $reason]))];
        $new = $return->exchangeSale;

        if ($new !== null) {
            $problems[] = $this->attempt(fn () => $this->prints->printReceipt($new, $register, $user), fn (string $reason) => __('ricevuta della nuova vendita non stampata. :reason', ['reason' => $reason]));
        }

        $note = Gate::allows(Permission::IssueDocuments->value) ? $return->creditNote : null;

        if ($note !== null && $request->boolean('print_note')) {
            $problems[] = $this->attempt(fn () => $this->prints->printInvoice($note, $register, $user), fn (string $reason) => __('nota di credito non stampata. :reason', ['reason' => $reason]));
        }

        $recipient = $note?->customer()->email;

        if ($note !== null && $recipient !== null && $request->boolean('email_note')) {
            $problems[] = $this->attempt(function () use ($emails, $note, $recipient, $user): null {
                $emails->send($note, $recipient, $user);

                return null;
            }, fn (string $reason) => __('email non inviata. :reason', ['reason' => $reason]));
        }

        return array_values(array_filter($problems, fn (?string $problem) => $problem !== null));
    }

    /**
     * @param  Closure(): (PrintJob|null)  $work
     * @param  Closure(string): string  $message  cosa dire, con il motivo
     */
    private function attempt(Closure $work, Closure $message): ?string
    {
        try {
            $reason = $work()?->error;
        } catch (PrintRefused|InvoiceRefused $refused) {
            $reason = $refused->getMessage();
        } catch (Throwable $exception) {
            report($exception);

            return $message(__('Errore dell\'app.'));
        }

        return $reason === null ? null : $message($reason);
    }
}
