<?php

namespace App\Http\Requests\Stock;

use App\Models\Location;
use App\Models\Variant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Una sede e i pezzi di ogni variante. Le quantità vuote o a zero non contano.
 */
abstract class QuantitiesRequest extends FormRequest
{
    /** Cosa dire se non c'è nemmeno un pezzo. */
    protected function emptyMessage(): string
    {
        return __('Scrivi almeno un pezzo.');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function quantityRules(): array
    {
        return [
            'quantities' => ['present', 'array', 'list', 'max:2000'],
            'quantities.*.variant_id' => ['bail', 'required', 'integer', Rule::in($this->variantIds())],
            'quantities.*.qty' => ['bail', 'nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * @return array<int, mixed>
     */
    protected function locationRules(): array
    {
        return ['bail', 'required', 'integer', Rule::in(Location::query()->pluck('id'))];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantities.*.qty.min' => __('I pezzi si scrivono senza segno.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && array_sum(array_column($this->input('quantities'), 'qty')) === 0) {
                    $validator->errors()->add('quantities', $this->emptyMessage());
                }
            },
        ];
    }

    /**
     * Se una variante è scritta due volte, i pezzi si sommano.
     *
     * @return array<int, int> pezzi per id della variante
     */
    public function quantities(): array
    {
        $quantities = [];

        foreach ($this->validated('quantities') as $row) {
            $id = (int) $row['variant_id'];
            $quantities[$id] = ($quantities[$id] ?? 0) + (int) $row['qty'];
        }

        return array_filter($quantities);
    }

    public function location(string $field): Location
    {
        return Location::query()->findOrFail($this->integer($field));
    }

    /**
     * Delle varianti inviate, quelle che esistono. Valgono anche le
     * disattivate, perché possono avere ancora dei pezzi.
     *
     * @return array<int, int>
     */
    private function variantIds(): array
    {
        $sent = array_filter(
            Arr::flatten(Arr::wrap($this->input('quantities.*.variant_id'))),
            fn (mixed $id) => is_int($id) || (is_string($id) && ctype_digit($id)),
        );

        return Variant::query()->whereKey(array_unique($sent))->pluck('id')->all();
    }
}
