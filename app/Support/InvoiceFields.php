<?php

namespace App\Support;

use App\Enums\CustomerKind;
use App\Rules\ItalianTaxId;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Le regole dei dati che vanno in fattura. Stanno qui perché servono in cassa,
 * da /vendite e nelle impostazioni.
 */
class InvoiceFields
{
    /** Codici che si scrivono senza spazi e in maiuscolo. */
    private const CODES = ['vat_number', 'tax_code', 'province', 'sdi_code', 'zip'];

    private const EMAILS = ['email', 'pec'];

    /**
     * Toglie spazi e differenze di maiuscole, così chi copia un dato da un
     * documento non riceve un errore.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function tidy(array $data): array
    {
        foreach ($data as $field => $value) {
            if (! is_string($value)) {
                continue;
            }

            $value = trim((string) preg_replace('/\s+/u', ' ', $value));

            if (in_array($field, self::CODES, true)) {
                $value = mb_strtoupper(str_replace([' ', '.', '-'], '', $value));
            } elseif (in_array($field, self::EMAILS, true)) {
                $value = mb_strtolower(str_replace(' ', '', $value));
            }

            // Sulle fatture la partita IVA è spesso scritta con la sigla del Paese.
            $data[$field] = $field === 'vat_number' ? (string) preg_replace('/^IT(?=\d)/', '', $value) : $value;

            if ($data[$field] === '') {
                $data[$field] = null;
            }
        }

        return $data;
    }

    /**
     * @param  string  $prefix  per esempio "customer."
     * @return array<string, array<int, ValidationRule|\Illuminate\Contracts\Validation\Rule|string|object>>
     */
    public static function customerRules(string $prefix = ''): array
    {
        $person = "{$prefix}kind,".CustomerKind::Person->value;
        $company = "{$prefix}kind,".CustomerKind::Company->value;

        return [
            "{$prefix}kind" => ['bail', 'required', Rule::enum(CustomerKind::class)],
            "{$prefix}first_name" => ["exclude_unless:{$person}", 'bail', 'required', 'string', 'max:60'],
            "{$prefix}last_name" => ["exclude_unless:{$person}", 'bail', 'required', 'string', 'max:60'],
            "{$prefix}name" => ["exclude_unless:{$company}", 'bail', 'required', 'string', 'max:80'],
            "{$prefix}vat_number" => ["exclude_unless:{$company}", 'bail', 'nullable', "required_without:{$prefix}tax_code", 'string', ItalianTaxId::vatNumber()],
            "{$prefix}tax_code" => ['bail', "required_if:{$person}", 'nullable', 'string', Rule::when(
                fn ($input) => data_get($input, "{$prefix}kind") === CustomerKind::Person->value,
                [ItalianTaxId::person()],
                [ItalianTaxId::company()],
            )],
            ...self::addressRules($prefix, 'required'),
            "{$prefix}sdi_code" => ["exclude_unless:{$company}", 'bail', 'nullable', 'string', self::sdiCode(...)],
            "{$prefix}pec" => ["exclude_unless:{$company}", 'bail', 'nullable', 'string', 'email:rfc', 'max:255'],
            "{$prefix}email" => ['bail', 'nullable', 'string', 'email:rfc', 'max:255'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function addressRules(string $prefix, string $presence): array
    {
        return [
            "{$prefix}address" => ['bail', $presence, 'string', 'max:60'],
            "{$prefix}zip" => ['bail', $presence, 'string', 'regex:/^\d{5}$/', 'not_in:00000'],
            "{$prefix}city" => ['bail', $presence, 'string', 'max:60'],
            "{$prefix}province" => ['bail', $presence, 'string', Rule::in(Province::CODES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $prefix = ''): array
    {
        $messages = [
            'kind.*' => 'Scegli se il cliente è un privato o un\'azienda.',
            'first_name.required' => 'Scrivi il nome.',
            'last_name.required' => 'Scrivi il cognome.',
            'name.required' => 'Scrivi la ragione sociale.',
            'vat_number.required_without' => 'Scrivi la partita IVA oppure il codice fiscale.',
            'tax_code.required_if' => 'Scrivi il codice fiscale.',
            'address.required' => 'Scrivi via e numero civico.',
            'zip.required' => 'Scrivi il CAP.',
            'zip.*' => 'Il CAP ha 5 cifre.',
            'city.required' => 'Scrivi il comune.',
            'province.required' => 'Scrivi la provincia.',
            'province.*' => 'Usa la sigla, per esempio MI.',
            'email.email' => 'Email non valida: controlla che ci siano la chiocciola e il dominio, per esempio nome@esempio.it.',
            'pec.email' => 'PEC non valida: controlla che ci siano la chiocciola e il dominio, per esempio nome@pec.it.',
        ];

        foreach (['first_name' => 60, 'last_name' => 60, 'name' => 80, 'address' => 60, 'city' => 60, 'email' => 255, 'pec' => 255] as $field => $max) {
            $messages["{$field}.max"] = "Al massimo {$max} caratteri.";
        }

        return array_combine(array_map(fn (string $key) => $prefix.$key, array_keys($messages)), $messages);
    }

    /**
     * Dai dati già controllati al cliente della fattura.
     *
     * @param  array<string, string|null>  $data
     */
    public static function customer(array $data): InvoiceCustomer
    {
        return InvoiceCustomer::from([
            ...$data,
            'country' => 'IT',
            'sdi_code' => $data['sdi_code'] ?? InvoiceCustomer::NO_SDI_CODE,
        ]);
    }

    private static function sdiCode(string $attribute, mixed $value, \Closure $fail): void
    {
        $length = mb_strlen((string) $value);

        if ($length === 6) {
            $fail('Servono 7 caratteri: ne hai scritti 6. I codici di 6 sono della Pubblica Amministrazione, che da qui non si fattura.');
        } elseif ($length !== 7) {
            $fail("Il codice destinatario ha 7 caratteri: ne hai scritti {$length}.");
        } elseif (preg_match('/^[A-Z0-9]{7}$/', (string) $value) !== 1) {
            $fail('Il codice destinatario contiene solo lettere e numeri.');
        }
    }
}
