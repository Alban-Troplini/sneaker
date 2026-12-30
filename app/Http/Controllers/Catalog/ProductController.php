<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ProductRequest;
use App\Models\Brand;
use App\Models\Product;
use App\Models\SizeSystem;
use App\Services\PricingService;
use App\Support\CategoryTree;
use App\Support\PageLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Non c'è l'eliminazione: i modelli si disattivano, così vendite e movimenti
 * conservano il loro articolo.
 */
class ProductController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): Response
    {
        $tree = new CategoryTree;
        $search = $request->string('cerca')->trim()->limit(100, '')->toString();
        $categoryId = $request->integer('categoria') ?: null;

        $products = Product::query()
            ->with('brand')
            ->search($search)
            ->when($categoryId, fn (Builder $query, int $id) => $query->whereIn('category_id', $tree->withDescendants($id)))
            ->orderByDesc('active')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('products/index', [
            'products' => array_map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand->name,
                'category' => $tree->path($product->category_id),
                'base_price_cents' => $product->base_price_cents,
                'active' => $product->active,
                'photo_url' => $product->photoUrl(),
            ], $products->items()),
            'pagination' => PageLinks::from($products),
            'filters' => ['cerca' => $search, 'categoria' => $categoryId],
            'categories' => $tree->options(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('products/form', ['product' => null, ...$this->formOptions()]);
    }

    public function store(ProductRequest $request, PricingService $pricing): RedirectResponse
    {
        $photo = $this->storePhoto($request);

        $product = $pricing->change(function () use ($request, $pricing, $photo): Product {
            $product = new Product([...$request->attributesToSave(), 'image_path' => $photo]);
            $pricing->setBasePrice($product, $request->basePriceCents(), $request->user());

            return $product;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Prodotto {$product->name} creato. Ora scegli colori e taglie."]);

        return to_route('products.variants.edit', $product);
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('products/form', [
            'product' => [
                ...$product->only(
                    'id', 'name', 'brand_id', 'category_id', 'season', 'materials',
                    'description', 'base_price_cents', 'vat_rate', 'min_stock', 'active',
                ),
                'photo_url' => $product->photoUrl(),
            ],
            ...$this->formOptions(),
        ]);
    }

    public function update(ProductRequest $request, Product $product, PricingService $pricing): RedirectResponse
    {
        $oldPhoto = $product->image_path;
        $newPhoto = $this->storePhoto($request);

        $product = $pricing->change(function () use ($request, $product, $pricing, $newPhoto): Product {
            $pricing->lock([$product->id]);
            $current = Product::query()->findOrFail($product->id)->fill($request->attributesToSave());

            if ($newPhoto !== null || $request->boolean('remove_photo')) {
                $current->image_path = $newPhoto;
            }

            $current->save();
            $pricing->setBasePrice($current, $request->basePriceCents(), $request->user());
            // In un'altra categoria possono valere altre promozioni.
            $pricing->syncPromotions([$current->id], $request->user());

            return $current;
        });

        if ($oldPhoto !== null && $oldPhoto !== $product->image_path) {
            Storage::disk(Product::PHOTO_DISK)->delete($oldPhoto);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Prodotto {$product->name} aggiornato."]);

        return to_route('products.index');
    }

    private function storePhoto(ProductRequest $request): ?string
    {
        $photo = $request->file('photo');

        if ($photo === null) {
            return null;
        }

        return $photo->store('products', Product::PHOTO_DISK)
            ?: throw new RuntimeException('Foto del prodotto non salvata.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
            'categories' => (new CategoryTree)->options(),
            'sizesBySystem' => SizeSystem::query()
                ->with('sizes')
                ->get()
                ->mapWithKeys(fn (SizeSystem $system) => [$system->id => $system->sizes->pluck('value')]),
            'vatRates' => Product::VAT_RATES,
        ];
    }
}
