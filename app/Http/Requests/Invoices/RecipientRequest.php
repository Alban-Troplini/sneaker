<?php

namespace App\Http\Requests\Invoices;

use App\Support\InvoiceFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A chi mandare un'email: anche un indirizzo diverso da quello della fattura.
 */
class RecipientRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(InvoiceFields::tidy($this->only('email')));
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['email' => ['bail', 'required', 'string', 'email:rfc', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['email.required' => 'Scrivi l\'indirizzo email.', ...InvoiceFields::messages()];
    }

    public function recipient(): string
    {
        return $this->validated('email');
    }
}
