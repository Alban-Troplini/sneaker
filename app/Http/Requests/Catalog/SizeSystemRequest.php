<?php

namespace App\Http\Requests\Catalog;

use App\Models\Size;
use App\Models\SizeSystem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Le taglie arrivano come testo, una per riga, nell'ordine in cui vanno mostrate.
 */
class SizeSystemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $text = $this->input('sizes');

        if (is_string($text)) {
            $lines = array_map(trim(...), preg_split('/\R/u', $text) ?: []);

            $this->merge(['sizes' => array_values(array_filter($lines, fn (string $line) => $line !== ''))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique(SizeSystem::class)->ignore($this->route('sizeSystem')),
            ],
            'sizes' => ['required', 'array', 'max:100'],
            'sizes.*' => ['string', 'max:20', 'distinct:ignore_case'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sizes.required' => 'Scrivi almeno una taglia.',
            'sizes.*.distinct' => 'La taglia ":input" è ripetuta.',
            'sizes.*.max' => 'La taglia ":input" supera i :max caratteri.',
        ];
    }

    /**
     * Una taglia con varianti, anche disattivate, non si può togliere.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $system = $this->route('sizeSystem');

                if (! $system instanceof SizeSystem || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $kept = array_map(Str::lower(...), $this->input('sizes'));
                $missing = $system->sizes()->whereHas('variants')->get()
                    ->reject(fn (Size $size) => in_array(Str::lower($size->value), $kept, true));

                if ($missing->isNotEmpty()) {
                    $validator->errors()->add('sizes', 'Queste taglie sono usate da un prodotto e non si possono togliere: '.$missing->implode('value', ', ').'.');
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public function sizes(): array
    {
        return array_values($this->validated('sizes'));
    }
}
