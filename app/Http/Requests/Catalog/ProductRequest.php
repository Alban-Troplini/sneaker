<?php

namespace App\Http\Requests\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Rules\Price;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProductRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'brand_id' => ['required', 'integer', Rule::exists(Brand::class, 'id')],
            'category_id' => ['required', 'integer', Rule::exists(Category::class, 'id')],
            'season' => ['nullable', 'string', 'max:255'],
            'materials' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'base_price' => ['bail', 'required', 'string', new Price],
            'vat_rate' => ['required', 'integer', Rule::in(Product::VAT_RATES)],
            'min_stock' => ['nullable', 'integer', 'between:0,999'],
            'active' => ['required', 'boolean'],
            // 2 MB è anche il limite predefinito di PHP: il browser riduce la foto prima dell'invio.
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['boolean'],
        ];
    }

    /**
     * Con le varianti già create si può passare solo a una categoria con le stesse taglie.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $product = $this->route('product');
                $category = Category::query()->find($this->integer('category_id'));

                if ($product instanceof Product
                    && $category !== null
                    && $category->size_system_id !== $product->category->size_system_id
                    && $product->variants()->exists()) {
                    $validator->errors()->add('category_id', 'Questa categoria ha taglie diverse da quelle già create per il prodotto.');
                }
            },
        ];
    }

    /**
     * I campi della tabella, esclusi la foto e il prezzo.
     *
     * @return array<string, mixed>
     */
    public function attributesToSave(): array
    {
        return [
            ...$this->safe(['name', 'season', 'materials', 'description']),
            'brand_id' => $this->integer('brand_id'),
            'category_id' => $this->integer('category_id'),
            'vat_rate' => $this->integer('vat_rate'),
            'min_stock' => $this->filled('min_stock') ? $this->integer('min_stock') : null,
            'active' => $this->boolean('active'),
        ];
    }

    public function basePriceCents(): int
    {
        return (int) Money::toCents($this->validated('base_price'));
    }
}
