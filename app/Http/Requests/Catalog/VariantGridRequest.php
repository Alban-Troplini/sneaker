<?php

namespace App\Http\Requests\Catalog;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * La griglia di un modello: per ogni colore, le taglie attive.
 * `original` è il nome già salvato del colore, vuoto se il colore è nuovo.
 */
class VariantGridRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'colors' => ['required', 'array', 'list', 'max:50'],
            'colors.*.original' => ['nullable', 'string', 'distinct', Rule::in($this->savedColors())],
            'colors.*.name' => ['required', 'string', 'max:50'],
            'colors.*.size_ids' => ['present', 'array', 'list', 'max:100'],
            'colors.*.size_ids.*' => [
                'integer',
                Rule::in($this->product()->category->sizeSystem->sizes->pluck('id')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'colors.required' => 'Aggiungi almeno un colore.',
            'colors.*.name.required' => 'Scrivi il nome del colore.',
            'colors.*.name.max' => 'Il nome del colore non può superare :max caratteri.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $seen = [];

                foreach ($this->colors() as $index => $color) {
                    // Un nome salvato resta occupato anche se nello stesso invio quel colore cambia nome.
                    $taken = array_map($this->key(...), array_diff($this->savedColors(), [$color['original']]));
                    $key = $this->key($color['name']);

                    if (in_array($key, [...$seen, ...$taken], true)) {
                        $validator->errors()->add("colors.{$index}.name", "Il colore \"{$color['name']}\" c'è già.");
                    }

                    if ($color['original'] === null && $color['size_ids'] === []) {
                        $validator->errors()->add("colors.{$index}.size_ids", 'Scegli almeno una taglia.');
                    }

                    $seen[] = $key;
                }
            },
        ];
    }

    /**
     * @return list<array{original: string|null, name: string, size_ids: list<int>}>
     */
    public function colors(): array
    {
        return array_map(fn (array $color) => [
            'original' => $color['original'] ?? null,
            'name' => $color['name'],
            'size_ids' => array_values(array_unique(array_map(intval(...), $color['size_ids']))),
        ], array_values($this->input('colors')));
    }

    /**
     * @return list<string>
     */
    private function savedColors(): array
    {
        return array_values($this->product()->variants->pluck('color')->unique()->all());
    }

    /** Come MySQL, che considera uguali maiuscole e accenti. */
    private function key(string $color): string
    {
        return Str::lower(Str::ascii($color));
    }

    private function product(): Product
    {
        $product = $this->route('product');
        assert($product instanceof Product);

        return $product;
    }
}
