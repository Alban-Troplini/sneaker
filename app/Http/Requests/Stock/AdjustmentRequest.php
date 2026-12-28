<?php

namespace App\Http\Requests\Stock;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Pezzi da aggiungere o togliere in una sede, tutti per lo stesso motivo.
 */
class AdjustmentRequest extends QuantitiesRequest
{
    private const ADD = 'aggiungi';

    private const REMOVE = 'togli';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'location_id' => $this->locationRules(),
            'direction' => ['required', Rule::in([self::ADD, self::REMOVE])],
            'motive' => ['required', 'string', 'max:255'],
            'accept_shortage' => ['boolean'],
            ...$this->quantityRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'location_id.required' => 'Scegli la sede.',
            'direction.required' => 'Scegli se aggiungere o togliere pezzi.',
            'motive.required' => 'Scrivi il motivo della rettifica.',
        ];
    }

    /**
     * @return array<int, int> pezzi per id della variante, con segno
     */
    public function signedQuantities(): array
    {
        $sign = $this->validated('direction') === self::REMOVE ? -1 : 1;

        return array_map(fn (int $qty) => $sign * $qty, $this->quantities());
    }
}
