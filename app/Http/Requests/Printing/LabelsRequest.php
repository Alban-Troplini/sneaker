<?php

namespace App\Http\Requests\Printing;

use App\Enums\PrinterType;
use App\Enums\ReceiptStatus;
use App\Http\Requests\Stock\QuantitiesRequest;
use App\Models\GoodsReceipt;
use App\Models\Printer;
use App\Services\PrintService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Quante etichette stampare di ogni variante, e su quale stampante.
 */
class LabelsRequest extends QuantitiesRequest
{
    protected function emptyMessage(): string
    {
        return 'Scrivi quante etichette vuoi stampare.';
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'printer_id' => ['bail', 'required', 'integer', Rule::in(Printer::query()->usable(PrinterType::Labels)->pluck('id'))],
            'receipt_id' => ['bail', 'nullable', 'integer', Rule::exists(GoodsReceipt::class, 'id')->where('status', ReceiptStatus::Confirmed)],
            'promotion_prices' => ['boolean'],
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
            'printer_id.required' => 'Scegli la stampante.',
            'printer_id.in' => 'Scegli una stampante di etichette attiva.',
            'receipt_id.exists' => 'Le etichette di un carico si stampano dopo la conferma.',
            'quantities.*.qty.min' => 'Il numero di etichette si scrive senza segno.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            ...parent::after(),
            function (Validator $validator): void {
                $max = PrintService::MAX_LABELS;

                if ($validator->errors()->isEmpty() && array_sum(array_column($this->input('quantities'), 'qty')) > $max) {
                    $validator->errors()->add('quantities', "In una volta si stampano al massimo {$max} etichette: dividile in più stampe.");
                }
            },
        ];
    }

    public function printer(): Printer
    {
        return Printer::query()->findOrFail($this->integer('printer_id'));
    }

    public function receipt(): ?GoodsReceipt
    {
        return $this->filled('receipt_id') ? GoodsReceipt::query()->findOrFail($this->integer('receipt_id')) : null;
    }
}
