<?php

namespace App\Http\Requests\Stock;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Merce da spostare. `accept_shortage` arriva solo dopo l'avviso che i pezzi
 * non bastano.
 */
class TransferRequest extends QuantitiesRequest
{
    protected function emptyMessage(): string
    {
        return __('Scrivi quanti pezzi vuoi trasferire.');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from_location_id' => $this->locationRules(),
            'to_location_id' => [...$this->locationRules(), 'different:from_location_id'],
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
            'from_location_id.required' => __('Scegli la sede di partenza.'),
            'to_location_id.required' => __('Scegli la sede di arrivo.'),
            'to_location_id.different' => __('L\'arrivo deve essere diverso dalla partenza.'),
        ];
    }
}
