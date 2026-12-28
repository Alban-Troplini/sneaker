<?php

namespace App\Http\Requests\Stock;

use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\Supplier;
use App\Models\Variant;
use App\Rules\Price;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Un carico in bozza. Ogni elemento di `items` è un modello con un solo costo
 * e la quantità di ogni variante; le quantità vuote o a zero non contano.
 */
class GoodsReceiptRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['bail', 'required', 'integer', Rule::in($this->supplierIds())],
            'location_id' => ['bail', 'required', 'integer', Rule::in(Location::query()->receivable()->pluck('id'))],
            'document_no' => ['nullable', 'string', 'max:50'],
            'received_at' => ['bail', 'required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:today'],
            'items' => ['required', 'array', 'list', 'max:200'],
            'items.*.unit_cost' => ['bail', 'required', 'string', new Price('costo')],
            'items.*.quantities' => ['present', 'array', 'list', 'max:500'],
            'items.*.quantities.*.variant_id' => ['bail', 'required', 'integer', Rule::in($this->variantIds())],
            'items.*.quantities.*.qty' => ['bail', 'nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Aggiungi almeno un articolo.',
            'received_at.before_or_equal' => 'La data di arrivo non può essere nel futuro.',
            'items.*.quantities.*.variant_id.in' => 'Questa taglia non è più attiva.',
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

                foreach ($this->input('items') as $index => $item) {
                    if (array_sum(array_column($item['quantities'], 'qty')) === 0) {
                        $validator->errors()->add("items.{$index}.quantities", 'Scrivi quanti pezzi sono arrivati.');
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function receiptAttributes(): array
    {
        return $this->safe()->only(['supplier_id', 'location_id', 'document_no', 'received_at']);
    }

    /**
     * @return list<array{variant_id: int, qty: int, unit_cost_cents: int}>
     */
    public function lines(): array
    {
        $lines = [];

        foreach ($this->validated('items') as $item) {
            foreach ($item['quantities'] as $row) {
                if ((int) $row['qty'] > 0) {
                    $lines[] = [
                        'variant_id' => (int) $row['variant_id'],
                        'qty' => (int) $row['qty'],
                        'unit_cost_cents' => (int) Money::toCents($item['unit_cost']),
                    ];
                }
            }
        }

        return $lines;
    }

    /**
     * I fornitori attivi e quello già scelto in questa bozza.
     *
     * @return array<int, int>
     */
    private function supplierIds(): array
    {
        return Supplier::query()
            ->where('active', true)
            ->when($this->receipt(), fn (Builder $query, GoodsReceipt $receipt) => $query->orWhere('id', $receipt->supplier_id))
            ->pluck('id')
            ->all();
    }

    /**
     * Delle varianti inviate, quelle attive e quelle già in questa bozza.
     *
     * @return array<int, int>
     */
    private function variantIds(): array
    {
        $sent = array_filter(
            Arr::flatten(Arr::wrap($this->input('items.*.quantities.*.variant_id'))),
            fn (mixed $id) => is_int($id) || (is_string($id) && ctype_digit($id)),
        );

        return Variant::query()
            ->whereKey(array_unique($sent))
            ->where(fn (Builder $query) => $query
                ->where('active', true)
                ->when($this->receipt(), fn (Builder $query, GoodsReceipt $receipt) => $query
                    ->orWhereIn('id', $receipt->lines()->select('variant_id'))))
            ->pluck('id')
            ->all();
    }

    private function receipt(): ?GoodsReceipt
    {
        $receipt = $this->route('receipt');

        return $receipt instanceof GoodsReceipt ? $receipt : null;
    }
}
