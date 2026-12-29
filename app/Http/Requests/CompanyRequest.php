<?php

namespace App\Http\Requests;

use App\Rules\ItalianTaxId;
use App\Support\InvoiceFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * I dati dell'azienda. Si possono salvare anche a metà: cosa manca per emettere
 * fattura lo dice InvoiceCompany. Quello che c'è, però, deve essere giusto.
 */
class CompanyRequest extends FormRequest
{
    /** Per ora l'app calcola l'IVA, quindi conosce solo il regime ordinario. */
    public const TAX_REGIMES = ['RF01'];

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
            'name' => ['bail', 'nullable', 'string', 'max:80'],
            ...InvoiceFields::addressRules('', 'nullable'),
            'vat_number' => ['bail', 'nullable', 'string', ItalianTaxId::vatNumber()],
            'tax_code' => ['bail', 'nullable', 'string', ItalianTaxId::company()],
            'phone' => ['bail', 'nullable', 'string', 'max:30'],
            'email' => ['bail', 'nullable', 'string', 'email:rfc', 'max:255'],
            'tax_regime' => ['bail', 'nullable', Rule::in(self::TAX_REGIMES)],
            'rea' => ['bail', 'nullable', 'string', 'regex:/^[A-Za-z]{2}[ -]?\d{1,20}$/'],
            'notice' => ['bail', 'required', 'string', 'max:250'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...InvoiceFields::messages(),
            'rea.*' => 'Scrivi sigla della provincia e numero, per esempio MI-1234567.',
            'notice.required' => 'Scrivi la dicitura: dice che la fattura è una copia di cortesia.',
            'notice.max' => 'Al massimo 250 caratteri.',
        ];
    }
}
