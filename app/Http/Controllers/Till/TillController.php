<?php

namespace App\Http\Controllers\Till;

use App\Enums\LocationType;
use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Product;
use App\Models\Register;
use App\Services\ShopMailService;
use App\Support\CartOverview;
use App\Support\ShopSettings;
use App\Support\StockOverview;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La schermata cassa. La usano i venditori: niente costi e fornitori.
 */
class TillController extends Controller
{
    /** Sta nel dispositivo, non nella sessione: resta anche se cambia il venditore. */
    public const COOKIE = 'cassa';

    private const PER_LIST = 20;

    public function show(Request $request, CartOverview $overview, ShopSettings $settings, ShopMailService $mail): Response
    {
        $registers = Register::query()->where('active', true)->orderBy('id')->get(['id', 'name']);
        $register = $registers->firstWhere('id', (int) $request->cookie(self::COOKIE));

        return Inertia::render('till/show', [
            'registers' => $registers->map->only(['id', 'name']),
            'register' => $register?->only(['id', 'name']),
            'state' => $register === null ? null : $overview->state($register),
            'shop_id' => Location::ofType(LocationType::Shop)->id,
            'invoicing' => [
                // Cosa manca tra i dati dell'azienda: senza, si dà solo la ricevuta.
                'missing' => $settings->company()->missing(),
                'mail_ready' => $mail->isReady(),
            ],
        ]);
    }

    public function choose(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['register_id' => ['bail', 'required', 'integer', Rule::exists(Register::class, 'id')->where('active', true)]],
            ['register_id.*' => __('Scegli una cassa attiva.')],
        );

        Cookie::queue(Cookie::forever(self::COOKIE, (string) $data['register_id']));

        return to_route('till.show');
    }

    /**
     * Gli articoli in vendita, da cercare a mano. Senza testo sono tutti, venti alla volta.
     */
    public function products(Request $request, StockOverview $overview): JsonResponse
    {
        $products = Product::query()
            ->sellable()
            ->lookup($request->string('cerca')->trim()->limit(100, '')->toString())
            ->orderBy('name')
            ->orderBy('id')
            ->simplePaginate(self::PER_LIST, pageName: 'pagina');

        return response()->json([
            'products' => $overview->products(new Collection($products->items())),
            'more' => $products->hasMorePages(),
        ]);
    }
}
