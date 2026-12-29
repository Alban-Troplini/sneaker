<?php

namespace App\Http\Requests\Invoices;

use App\Support\InvoiceCustomer;
use App\Support\InvoiceFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * I dati del cliente di una fattura.
 */
class CustomerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->replace(InvoiceFields::tidy($this->all()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...InvoiceFields::customerRules(),
            'print_invoice' => ['boolean'],
            'email_invoice' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return InvoiceFields::messages();
    }

    public function customer(): InvoiceCustomer
    {
        return InvoiceFields::customer($this->safe(InvoiceCustomer::FIELDS));
    }
}
