<?php

namespace App\Http\Requests\Stock;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Validator;

/**
 * I pezzi contati. Qui zero vuol dire "non ce ne sono" e vuoto "non contato".
 */
class StockCountLinesRequest extends QuantitiesRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->quantityRules();
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && $this->input('quantities') === []) {
                    $validator->errors()->add('quantities', 'Scrivi quanti pezzi hai contato.');
                }
            },
        ];
    }

    /**
     * @return array<int, int|null> pezzi per id della variante
     */
    public function counted(): array
    {
        $counted = [];

        foreach ($this->validated('quantities') as $row) {
            $counted[(int) $row['variant_id']] = isset($row['qty']) ? (int) $row['qty'] : null;
        }

        return $counted;
    }
}
