<?php

namespace App\Models;

use App\Enums\InvoiceType;
use App\Support\InvoiceCompany;
use App\Support\InvoiceCustomer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Una fattura o una nota di credito emessa. La crea solo InvoiceService, con dati dell'azienda, del
 * cliente, righe e totali copiati in quel momento: poi non si modifica e non si
 * elimina. PDF ed email leggono solo da qui, mai dal catalogo.
 *
 * @property int $id
 * @property InvoiceType $type
 * @property int $year
 * @property int $number progressivo per tipo e anno, senza salti
 * @property CarbonImmutable $issued_at
 * @property int|null $sale_id la vendita fatturata; vuoto per una nota di credito
 * @property int|null $return_id il reso, solo per una nota di credito
 * @property int|null $related_invoice_id la fattura che la nota corregge
 * @property string $customer_name
 * @property array<string, string|null> $company_data
 * @property array<string, string|null> $customer_data
 * @property list<array{code: string, name: string, brand: string, color: string, size: string, qty: int, unit_price_cents: int, total_cents: int, vat_rate: int, list_price_cents?: int, promotion?: string}> $lines_data
 * @property array{total_cents: int, vat: list<array{rate: int, taxable_cents: int, vat_cents: int, total_cents: int}>, payments: list<array{method: string, amount_cents: int}>, sale: array{code: string, sold_at: string, register: string}, return?: array{code: string, returned_at: string, register: string}, invoice?: array{label: string, issued_at: string}} $totals_data
 * @property int $user_id
 * @property-read Sale|null $sale
 * @property-read SaleReturn|null $return
 * @property-read Invoice|null $related
 * @property-read Collection<int, Invoice> $creditNotes le note che correggono questa fattura
 * @property-read User $user
 * @property-read Collection<int, EmailLog> $emails dalla più recente
 */
class Invoice extends Model
{
    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Una fattura emessa non si modifica e non si elimina.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'year' => 'integer',
            'number' => 'integer',
            'issued_at' => 'immutable_datetime',
            'sale_id' => 'integer',
            'return_id' => 'integer',
            'related_invoice_id' => 'integer',
            'company_data' => 'array',
            'customer_data' => 'array',
            'lines_data' => 'array',
            'totals_data' => 'array',
            'user_id' => 'integer',
        ];
    }

    /**
     * Il numero come si scrive: 5/2027.
     */
    public function label(): string
    {
        return "{$this->number}/{$this->year}";
    }

    /**
     * "Fattura 5/2027" oppure "Nota di credito 2/2027".
     */
    public function title(): string
    {
        return "{$this->type->title()} {$this->label()}";
    }

    /**
     * Quanto basta per un collegamento.
     *
     * @return array{id: int, label: string}
     */
    public function reference(): array
    {
        return ['id' => $this->id, 'label' => $this->label()];
    }

    public function isCreditNote(): bool
    {
        return $this->type === InvoiceType::CreditNote;
    }

    public function company(): InvoiceCompany
    {
        return InvoiceCompany::from($this->company_data);
    }

    public function customer(): InvoiceCustomer
    {
        return InvoiceCustomer::from($this->customer_data);
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<SaleReturn, $this>
     */
    public function return(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class, 'return_id');
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function related(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_invoice_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'related_invoice_id')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<EmailLog, $this>
     */
    public function emails(): HasMany
    {
        return $this->hasMany(EmailLog::class)->orderByDesc('id');
    }
}
