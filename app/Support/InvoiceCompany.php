<?php

namespace App\Support;

/**
 * I dati dell'azienda, come stanno nelle impostazioni o in una fattura già
 * emessa. Il regime fiscale e il REA serviranno per l'XML.
 */
readonly class InvoiceCompany
{
    /** I campi da compilare per emettere fattura, con il nome da mostrare. */
    private const REQUIRED = [
        'name' => 'ragione sociale',
        'address' => 'indirizzo',
        'zip' => 'CAP',
        'city' => 'comune',
        'province' => 'provincia',
        'vat_number' => 'partita IVA',
        'tax_code' => 'codice fiscale',
    ];

    public const FIELDS = ['name', 'address', 'zip', 'city', 'province', 'vat_number', 'tax_code', 'phone', 'email', 'tax_regime', 'rea', 'notice'];

    public function __construct(
        public ?string $name,
        public ?string $address,
        public ?string $zip,
        public ?string $city,
        public ?string $province,
        public ?string $vat_number,
        public ?string $tax_code,
        public ?string $phone,
        public ?string $email,
        /** Il codice del tracciato XML, per esempio RF01. Vuoto finché non è deciso. */
        public ?string $tax_regime,
        public ?string $rea,
        /** La dicitura in fondo alla fattura. */
        public ?string $notice,
    ) {}

    /**
     * @param  array<string, string|null>  $data
     */
    public static function from(array $data): self
    {
        return new self(...array_map(fn (string $field) => $data[$field] ?? null, self::FIELDS));
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * Cosa manca per emettere fattura.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        return array_values(array_filter(
            self::REQUIRED,
            fn (string $field) => ($this->{$field} ?? '') === '',
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /** "20100 Milano (MI)", con quello che c'è. */
    public function place(): string
    {
        return trim(implode(' ', array_filter([$this->zip, $this->city, $this->province ? "({$this->province})" : null])));
    }
}
