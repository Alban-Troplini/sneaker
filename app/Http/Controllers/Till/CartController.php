<?php

namespace App\Http\Controllers\Till;

use App\Enums\Permission;
use App\Exceptions\CartRefused;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Product;
use App\Models\Register;
use App\Models\Sale;
use App\Models\Variant;
use App\Services\CartService;
use App\Support\CartOverview;
use App\Support\ScanCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Le operazioni sul carrello di una cassa. Rispondono in JSON con il carrello
 * aggiornato, perché le letture arrivano una dietro l'altra.
 */
class CartController extends Controller
{
    public function __construct(private CartService $carts, private CartOverview $overview) {}

    public function show(Register $register): JsonResponse
    {
        return $this->state($register);
    }

    /**
     * Un codice letto dal lettore, o scritto a mano con la sua lettera.
     */
    public function scan(Request $request, Register $register): JsonResponse
    {
        $data = $request->validate(['code' => ['bail', 'required', 'string', 'max:100']]);
        $text = trim($data['code']);
        $code = ScanCode::normalize($text);

        // "V8" può essere un codice scritto in breve, ma anche un nome: se il nome c'è, si cerca.
        if ($code === null || (strtoupper($text) !== $code && Product::query()->sellable()->search($text)->exists())) {
            return response()->json(['search' => $text]);
        }

        if (ScanCode::isSale($code)) {
            return $this->openReturn($code);
        }

        $variant = Variant::query()->where('qr_code', $code)->first()
            ?? throw new CartRefused(__('Nessun articolo con il codice :code.', ['code' => $code]));

        return $this->add($request, $register, $variant);
    }

    /**
     * Il QR di una vendita apre il suo reso. Il carrello resta com'è.
     */
    private function openReturn(string $code): JsonResponse
    {
        if (! Gate::allows(Permission::HandleReturns->value)) {
            throw new CartRefused(__(':code è il codice di una vendita, ma non hai il permesso di fare resi.', ['code' => $code]));
        }

        if (Sale::query()->where('code', $code)->doesntExist()) {
            throw new CartRefused(__('Nessuna vendita con il codice :code.', ['code' => $code]));
        }

        return response()->json(['return_url' => route('returns.create', ['vendita' => $code])]);
    }

    public function add(Request $request, Register $register, Variant $variant): JsonResponse
    {
        $qty = $this->carts->add($register, $variant, $request->user());

        return $this->state($register, ['added' => [...$variant->label(), 'qty' => $qty]]);
    }

    /**
     * `change` viene dai pulsanti più e meno, `qty` dal campo: così due tocchi
     * veloci contano due volte anche se la pagina non si è ancora aggiornata.
     */
    public function update(Request $request, Register $register, Variant $variant): JsonResponse
    {
        $data = $request->validate([
            'change' => ['required_without:qty', 'integer', 'in:-1,1'],
            'qty' => ['required_without:change', 'integer', 'between:1,'.CartService::MAX_QTY],
        ], [
            'qty.*' => __('Scrivi un numero di pezzi da 1 a :max.', ['max' => CartService::MAX_QTY]),
        ]);

        isset($data['qty'])
            ? $this->carts->setQty($register, $variant, (int) $data['qty'])
            : $this->carts->change($register, $variant, (int) $data['change']);

        return $this->state($register);
    }

    public function remove(Register $register, Variant $variant): JsonResponse
    {
        $this->carts->remove($register, $variant);

        return $this->state($register);
    }

    public function clear(Register $register): JsonResponse
    {
        $this->carts->clear($register);

        return $this->state($register);
    }

    public function suspend(Request $request, Register $register): JsonResponse
    {
        $this->carts->suspend($register, $request->user());

        return $this->state($register);
    }

    public function resume(Request $request, Register $register, Cart $cart): JsonResponse
    {
        $this->carts->resume($register, $cart, $request->user());

        return $this->state($register);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function state(Register $register, array $extra = []): JsonResponse
    {
        return response()->json(['state' => $this->overview->state($register), ...$extra]);
    }
}
