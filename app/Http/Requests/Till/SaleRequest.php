<?php

namespace App\Http\Requests\Till;

use App\Enums\Permission;
use App\Support\InvoiceCustomer;
use App\Support\InvoiceFields;
use App\Support\SalePayment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Qui si controlla solo la forma: i conti li fa SaleService, con i prezzi veri.
 */
class SaleRequest extends FormRequest
{
    /** Oltre 99.999,99 € è quasi certamente un errore di battitura. */
    public const MAX_CENTS = 9_999_999;

    public function authorize(): bool
    {
        return ! $this->wantsInvoice() || Gate::allows(Permission::IssueDocuments->value);
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('customer'))) {
            $this->merge(['customer' => InvoiceFields::tidy($this->input('customer'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $cents = ['required', 'integer', 'min:0'];

        return [
            'client_uuid' => ['required', 'uuid'],
            'cart_id' => ['required', 'integer'],
            'total_cents' => $cents,
            'cash_cents' => $cents,
            'card_cents' => $cents,
            'cash_received_cents' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_CENTS],
            // Con il cliente si emette la fattura, senza si dà la ricevuta.
            'customer' => ['nullable', 'array'],
            ...($this->wantsInvoice() ? InvoiceFields::customerRules('customer.') : []),
            'print_invoice' => ['boolean'],
            'print_receipt' => ['boolean'],
            'email_invoice' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cash_received_cents.*' => __('I contanti ricevuti vanno da zero a 99.999,99 €.'),
            ...InvoiceFields::messages('customer.'),
        ];
    }

    public function payment(): SalePayment
    {
        return new SalePayment(
            $this->string('client_uuid')->lower()->toString(),
            $this->integer('cart_id'),
            $this->integer('total_cents'),
            $this->integer('cash_cents'),
            $this->integer('card_cents'),
            $this->filled('cash_received_cents') ? $this->integer('cash_received_cents') : null,
        );
    }

    public function customer(): ?InvoiceCustomer
    {
        return $this->wantsInvoice() ? InvoiceFields::customer($this->validated('customer')) : null;
    }

    private function wantsInvoice(): bool
    {
        return $this->filled('customer');
    }
}
