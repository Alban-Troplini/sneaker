<?php

namespace App\Http\Controllers;

use App\Models\Variant;
use App\Services\PricingService;
use App\Support\CategoryTree;
use App\Support\QrCode;
use App\Support\ScanCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dal codice alla variante. È aperta anche ai venditori: niente costi.
 */
class ArticleController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $text = $request->string('codice')->trim()->limit(50, '')->toString();
        $code = ScanCode::normalize($text);

        if ($code !== null && Variant::query()->where('qr_code', $code)->exists()) {
            return to_route('articles.show', $code);
        }

        return Inertia::render('articles/index', [
            'problem' => match (true) {
                $text === '' => null,
                $code === null => "\"{$text}\" non è un codice articolo.",
                ScanCode::isSale($code) => "{$code} è il codice di una vendita, non di un articolo.",
                default => "Nessun articolo con il codice {$code}.",
            },
        ]);
    }

    public function show(Variant $variant, PricingService $pricing): Response
    {
        $product = $variant->product;

        return Inertia::render('articles/show', [
            'article' => [
                'code' => $variant->qr_code,
                'product_id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand->name,
                'category' => (new CategoryTree)->path($product->category_id),
                'color' => $variant->color,
                'size' => $variant->size->value,
                'price_cents' => $pricing->priceCents($variant),
                'active' => $variant->active && $product->active,
                'photo_url' => $product->photoUrl(),
            ],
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
}
