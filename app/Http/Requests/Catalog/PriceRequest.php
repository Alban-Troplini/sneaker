<?php

namespace App\Http\Requests\Catalog;

use App\Models\Product;
use App\Rules\Price;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * I prezzi di un modello: quello base e, dove serve, quello della variante.
 */
class PriceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $product = $this->route('product');
        assert($product instanceof Product);

        return [
            'base_price' => ['bail', 'required', 'string', new Price],
            'variants' => ['present', 'array', 'list'],
            'variants.*.id' => ['required', 'integer', 'distinct', Rule::in($product->variants->modelKeys())],
            'variants.*.price' => ['bail', 'nullable', 'string', new Price],
        ];
    }

    public function basePriceCents(): int
    {
        return (int) Money::toCents($this->validated('base_price'));
    }

    /**
     * @return array<int, int|null> centesimi per id della variante, null se usa il prezzo base
     */
    public function variantPrices(): array
    {
        $prices = [];

        foreach ($this->validated('variants') as $row) {
            $price = $row['price'] ?? null;
            $prices[(int) $row['id']] = $price === null ? null : Money::toCents($price);
        }

        return $prices;
    }
}
