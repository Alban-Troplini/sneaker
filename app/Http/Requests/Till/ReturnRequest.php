<?php

namespace App\Http\Requests\Till;

use App\Enums\Permission;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Services\CartService;
use App\Support\ReturnDraft;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Qui si controlla solo la forma: pezzi, termini e conti li fa ReturnService.
 */
class ReturnRequest extends FormRequest
{
    private const MAX_LINES = 500;

    public function authorize(): bool
    {
        // Un cambio è anche una vendita.
        return blank($this->input('items')) || Gate::allows(Permission::Sell->value);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $cents = ['required', 'integer', 'min:0'];
        $qty = ['required', 'integer', 'between:1,'.CartService::MAX_QTY];

        return [
            'client_uuid' => ['required', 'uuid'],
            'sale_id' => ['required', 'integer'],
            'lines' => ['required', 'array', 'list', 'max:'.self::MAX_LINES],
            'lines.*.sale_line_id' => ['required', 'integer'],
            'lines.*.qty' => $qty,
            'lines.*.reason' => ['required', Rule::enum(ReturnReason::class)],
            'lines.*.condition' => ['required', Rule::enum(ReturnCondition::class)],
            'total_cents' => $cents,
            // Con i nuovi articoli è un cambio, senza è un rimborso.
            'items' => ['nullable', 'array', 'list', 'max:'.self::MAX_LINES],
            'items.*.variant_id' => ['required', 'integer', 'distinct', Rule::exists('variants', 'id')],
            'items.*.qty' => $qty,
            'items_total_cents' => $cents,
            'cash_cents' => $cents,
            'card_cents' => $cents,
            'cash_received_cents' => ['nullable', 'integer', 'min:0', 'max:'.SaleRequest::MAX_CENTS],
            'print_note' => ['boolean'],
            'email_note' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => __('Scegli almeno un pezzo da rendere.'),
            'lines.*.qty.*' => __('Scrivi quanti pezzi si rendono.'),
            'lines.*.reason.*' => __('Scegli il motivo di ogni articolo reso.'),
            'lines.*.condition.*' => __('Scegli la condizione di ogni articolo reso.'),
            'items.*.variant_id.*' => __('Un nuovo articolo non esiste più: toglilo e sceglilo di nuovo.'),
            'items.*.qty.*' => __('Per ogni nuovo articolo i pezzi vanno da 1 a :max.', ['max' => CartService::MAX_QTY]),
            'cash_received_cents.*' => __('I contanti ricevuti vanno da zero a 99.999,99 €.'),
        ];
    }

    public function draft(): ReturnDraft
    {
        $lines = [];

        // Due righe uguali diventano una, con i pezzi sommati.
        foreach ($this->validated('lines') as ['sale_line_id' => $id, 'qty' => $qty, 'reason' => $reason, 'condition' => $condition]) {
            $key = "{$id}-{$reason}-{$condition}";
            $lines[$key] ??= [
                'sale_line_id' => (int) $id,
                'qty' => 0,
                'reason' => ReturnReason::from($reason),
                'condition' => ReturnCondition::from($condition),
            ];
            $lines[$key]['qty'] += (int) $qty;
        }

        $items = [];

        foreach ($this->validated('items') ?? [] as ['variant_id' => $id, 'qty' => $qty]) {
            $items[(int) $id] = (int) $qty;
        }

        return new ReturnDraft(
            $this->string('client_uuid')->lower()->toString(),
            array_values($lines),
            $this->integer('total_cents'),
            $items,
            $this->integer('items_total_cents'),
            $this->integer('cash_cents'),
            $this->integer('card_cents'),
            $this->filled('cash_received_cents') ? $this->integer('cash_received_cents') : null,
        );
    }
}
