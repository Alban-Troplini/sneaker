<?php

namespace App\Http\Requests\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProductRequest extends FormRequest
{
    /** 99.999,99 €: oltre è quasi certamente un errore di battitura. */
    private const MAX_PRICE_CENTS = 9_999_999;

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
            'base_price' => ['bail', 'required', 'string', $this->validPrice(...)],
            'vat_rate' => ['required', 'integer', Rule::in(Product::VAT_RATES)],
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
     * I campi della tabella, foto esclusa.
     *
     * @return array<string, mixed>
     */
    public function attributesToSave(): array
    {
        return [
            ...$this->safe(['name', 'season', 'materials', 'description']),
            'brand_id' => $this->integer('brand_id'),
            'category_id' => $this->integer('category_id'),
            'base_price_cents' => Money::toCents($this->validated('base_price')),
            'vat_rate' => $this->integer('vat_rate'),
            'active' => $this->boolean('active'),
        ];
    }

    private function validPrice(string $attribute, mixed $value, Closure $fail): void
    {
        $cents = Money::toCents((string) $value);

        if ($cents === null) {
            $fail('Scrivi il prezzo in euro, per esempio 129,90.');
        } elseif ($cents === 0) {
            $fail('Il prezzo deve essere maggiore di zero.');
        } elseif ($cents > self::MAX_PRICE_CENTS) {
            $fail('Il prezzo non può superare 99.999,99 €.');
        }
    }
}
