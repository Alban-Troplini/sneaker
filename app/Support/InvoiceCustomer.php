<?php

namespace App\Support;

use App\Enums\CustomerKind;

/**
 * Il cliente di una fattura. Si salva solo dentro la fattura: non c'è
 * un'anagrafica. Nome e cognome restano separati perché l'XML li vuole così.
 */
readonly class InvoiceCustomer
{
    /** Il codice da usare se il cliente non dà né codice destinatario né PEC. */
    public const NO_SDI_CODE = '0000000';

    public const FIELDS = ['kind', 'name', 'first_name', 'last_name', 'vat_number', 'tax_code', 'address', 'zip', 'city', 'province', 'country', 'sdi_code', 'pec', 'email'];

    public function __construct(
        public ?string $kind,
        /** Solo per un'azienda. */
        public ?string $name,
        /** Solo per un privato. */
        public ?string $first_name,
        public ?string $last_name,
        public ?string $vat_number,
        public ?string $tax_code,
        public ?string $address,
        public ?string $zip,
        public ?string $city,
        public ?string $province,
        public ?string $country,
        public ?string $sdi_code,
        public ?string $pec,
        public ?string $email,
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

    public function fullName(): string
    {
        return $this->kind === CustomerKind::Person->value
            ? trim("{$this->first_name} {$this->last_name}")
            : (string) $this->name;
    }

    public function place(): string
    {
        return "{$this->zip} {$this->city} ({$this->province})";
    }
}
