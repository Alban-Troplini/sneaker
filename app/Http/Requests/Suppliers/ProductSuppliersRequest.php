<?php

namespace App\Http\Requests\Suppliers;

use App\Models\Product;
use App\Models\Supplier;
use App\Rules\Price;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tutti i fornitori di un prodotto: chi manca dall'elenco viene tolto.
 */
class ProductSuppliersRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $product = $this->route('product');
        assert($product instanceof Product);

        return [
            'suppliers' => ['present', 'array', 'list'],
            'suppliers.*.supplier_id' => [
                'bail', 'required', 'integer', 'distinct',
                Rule::in(Supplier::query()->selectableFor($product)->pluck('id')),
            ],
            'suppliers.*.supplier_code' => ['nullable', 'string', 'max:255'],
            'suppliers.*.last_cost' => ['bail', 'nullable', 'string', new Price('costo')],
            'suppliers.*.lead_days' => ['bail', 'nullable', 'integer', 'min:0', 'max:365'],
            'suppliers.*.min_qty' => ['bail', 'nullable', 'integer', 'min:1', 'max:99999'],
        ];
    }

    /**
     * @return array<int, array<string, int|string|null>> condizioni per id del fornitore
     */
    public function conditions(): array
    {
        $conditions = [];

        foreach ($this->validated('suppliers') as $row) {
            $conditions[(int) $row['supplier_id']] = [
                'supplier_code' => $row['supplier_code'] ?? null,
                'last_cost_cents' => isset($row['last_cost']) ? Money::toCents($row['last_cost']) : null,
                'lead_days' => isset($row['lead_days']) ? (int) $row['lead_days'] : null,
                'min_qty' => isset($row['min_qty']) ? (int) $row['min_qty'] : null,
            ];
        }

        return $conditions;
    }
}
