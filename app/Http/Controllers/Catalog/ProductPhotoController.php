<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductPhotoController extends Controller
{
    /**
     * L'indirizzo contiene la versione della foto, quindi la copia nel browser non scade.
     */
    public function __invoke(Product $product): StreamedResponse
    {
        $disk = Storage::disk(Product::PHOTO_DISK);

        abort_if($product->image_path === null || ! $disk->exists($product->image_path), 404);

        return $disk->response($product->image_path, headers: [
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
