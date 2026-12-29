<?php

namespace App\Http\Requests\Catalog;

use App\Enums\PromotionType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use App\Rules\Price;
use App\Rules\ShopTime;
use App\Support\Money;
use App\Support\PromotionDraft;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Una promozione, da salvare o solo da vedere in anteprima.
 */
class PromotionRequest extends FormRequest
{
    /** Prodotti scelti a uno a uno: per di più ci sono le categorie. */
    private const MAX_ITEMS = 500;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $percent = $this->input('type') === PromotionType::Percent->value;

        return [
            // Serve solo all'anteprima: la promozione che si sta cambiando.
            'promotion_id' => ['nullable', 'integer', Rule::exists(Promotion::class, 'id')],
            'name' => ['required', 'string', 'max:60'],
            'type' => ['required', Rule::enum(PromotionType::class)],
            'value' => $percent
                ? ['bail', 'required', 'integer', 'between:1,99']
                : ['bail', 'required', 'string', new Price],
            'starts_at' => ['bail', 'required', new ShopTime],
            'ends_at' => ['bail', 'required', new ShopTime],
            'active' => ['required', 'boolean'],
            'product_ids' => ['present', 'array', 'list', 'max:'.self::MAX_ITEMS],
            'product_ids.*' => ['integer', 'distinct', Rule::exists(Product::class, 'id')],
            'category_ids' => ['present', 'array', 'list'],
            'category_ids.*' => ['integer', 'distinct', Rule::exists(Category::class, 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Scrivi un nome: compare in cassa e sulla ricevuta.',
            'name.max' => 'Il nome può avere al massimo 60 lettere.',
            'type.*' => 'Scegli percentuale o prezzo fisso.',
            'value.required' => $this->input('type') === PromotionType::Fixed->value ? 'Scrivi il prezzo in promozione.' : 'Scrivi la percentuale di sconto.',
            'value.integer' => 'La percentuale è un numero intero da 1 a 99.',
            'value.between' => 'La percentuale va da 1 a 99.',
            'starts_at.required' => 'Scrivi quando comincia.',
            'ends_at.required' => 'Scrivi quando finisce.',
            'product_ids.max' => 'Al massimo '.self::MAX_ITEMS.' prodotti: per di più scegli una categoria.',
            'product_ids.*.exists' => 'Un prodotto non c\'è più: toglilo.',
            'category_ids.*.exists' => 'Una categoria non c\'è più: toglila.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('product_ids') === [] && $this->input('category_ids') === []) {
                    $validator->errors()->add('items', 'Scegli almeno un prodotto o una categoria.');
                }

                if ($validator->errors()->hasAny(['starts_at', 'ends_at'])) {
                    return;
                }

                if ($this->time('ends_at')->lte($this->time('starts_at'))) {
                    $validator->errors()->add('ends_at', 'La fine deve essere dopo l\'inizio.');
                } elseif ($this->boolean('active') && $this->time('ends_at')->isPast()) {
                    $validator->errors()->add('ends_at', 'La fine deve essere nel futuro.');
                }
            },
        ];
    }

    public function draft(): PromotionDraft
    {
        $type = PromotionType::from($this->validated('type'));

        return new PromotionDraft(
            $this->validated('name'),
            $type,
            $type === PromotionType::Percent ? $this->integer('value') : (int) Money::toCents($this->validated('value')),
            $this->time('starts_at'),
            $this->time('ends_at'),
            $this->boolean('active'),
            array_map(intval(...), $this->validated('product_ids')),
            array_map(intval(...), $this->validated('category_ids')),
        );
    }

    private function time(string $field): CarbonImmutable
    {
        $time = ShopTime::parse($this->string($field)->toString());
        assert($time !== null);

        return $time;
    }
}
