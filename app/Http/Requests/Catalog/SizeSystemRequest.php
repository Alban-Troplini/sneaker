<?php

namespace App\Http\Requests\Catalog;

use App\Models\SizeSystem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
     * @return list<string>
     */
    public function sizes(): array
    {
        return array_values($this->validated('sizes'));
    }
}
