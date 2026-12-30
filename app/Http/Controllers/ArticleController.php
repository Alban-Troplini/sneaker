<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Variant;
use App\Services\PricingService;
use App\Support\CategoryTree;
use App\Support\PageLinks;
use App\Support\QrCode;
use App\Support\ScanCode;
use App\Support\StockOverview;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ricerca degli articoli con le giacenze. È aperta anche ai venditori: niente costi.
 */
class ArticleController extends Controller
{
    private const PER_PAGE = 10;

    private const PER_LIST = 20;

    public function __construct(private StockOverview $overview) {}

    /**
     * Un codice apre la sua variante, un testo l'elenco dei modelli.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $text = $this->text($request);
        $code = ScanCode::normalize($text);

        // "574" può essere un codice ma anche un nome: se il nome c'è, si mostra l'elenco.
        $isName = $code === null || Product::query()->movable()->search($text)->exists();

        if (! $isName && Variant::query()->where('qr_code', $code)->exists()) {
            return to_route('articles.show', $code);
        }

        $products = Product::query()
            ->movable()
            ->lookup($text)
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('articles/index', [
            'search' => $text,
            'problem' => match (true) {
                $text === '' || ($isName && $products->total() > 0) => null,
                $isName => __('Nessun articolo trovato per ":searched".', ['searched' => $text]),
                ScanCode::isSale((string) $code) => __(':code è il codice di una vendita, non di un articolo.', ['code' => $code]),
                default => __('Nessun articolo con il codice :code.', ['code' => $code]),
            },
            'products' => $text === '' ? [] : $this->overview->products(new Collection($products->items())),
            'locations' => $this->overview->locations(),
            'pagination' => PageLinks::from($products),
        ]);
    }

    /**
     * Gli articoli da scegliere nei trasferimenti, nelle rettifiche e
     * nell'inventario. Senza testo sono tutti, venti alla volta.
     */
    public function list(Request $request): JsonResponse
    {
        $text = $this->text($request);
        $code = ScanCode::normalize($text);

        $products = Product::query()
            ->movable()
            ->lookup($text)
            ->orderBy('name')
            ->orderBy('id')
            ->simplePaginate(self::PER_LIST, pageName: 'pagina');

        return response()->json([
            'products' => $this->overview->products(new Collection($products->items())),
            'more' => $products->hasMorePages(),
            // Il lettore scrive il codice intero, con la lettera: allora si sa già quale taglia è.
            'variant_id' => $code !== null && ! ctype_digit($text)
                ? Variant::query()->where('qr_code', $code)->value('id')
                : null,
        ]);
    }

    public function show(Variant $variant, PricingService $pricing): Response
    {
        $product = $variant->product;

        return Inertia::render('articles/show', [
            'article' => [
                'id' => $variant->id,
                'code' => $variant->qr_code,
                'product_id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand->name,
                'category' => (new CategoryTree)->path($product->category_id),
                'color' => $variant->color,
                'size' => $variant->size->value,
                ...$pricing->quote($variant)->toArray(),
                'lowest' => ($pricing->lowest([$variant])[$variant->id] ?? null)?->toArray(),
                'active' => $variant->active && $product->active,
                'photo_url' => $product->photoUrl(),
            ],
            'product' => $this->overview->products(new Collection([$product]), [$variant->id])[0],
            'locations' => $this->overview->locations(),
        ]);
    }

    /**
     * Il codice di una variante non cambia mai, quindi nemmeno la sua immagine.
     */
    public function qr(Variant $variant): HttpResponse
    {
        return response(QrCode::svg($variant->qr_code), headers: [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    private function text(Request $request): string
    {
        return $request->string('cerca')->trim()->limit(100, '')->toString();
    }
}
