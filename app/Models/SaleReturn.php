<?php

namespace App\Models;

use App\Enums\InvoiceType;
use App\Enums\PaymentMethod;
use App\Enums\ReturnOutcome;
use App\Support\ScanCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use LogicException;

/**
 * Un reso registrato, con rimborso o cambio. Lo crea solo ReturnService: poi
 * non si modifica e non si elimina. Si chiama così perché `Return` è una parola
 * riservata di PHP.
 *
 * @property int $id
 * @property string $code per esempio R00000012
 * @property string $client_uuid nasce nella pagina: la stessa richiesta non rende due volte
 * @property int $sale_id la vendita da cui tornano i pezzi
 * @property int $register_session_id la cassa aperta su cui è registrato
 * @property int $user_id chi l'ha registrato
 * @property int $seller_id chi aveva fatto la vendita: il report toglie il reso a lui
 * @property ReturnOutcome $outcome
 * @property int|null $exchange_sale_id la nuova vendita, solo per un cambio
 * @property int $total_cents il valore dei pezzi resi, al prezzo pagato
 * @property CarbonImmutable $returned_at
 * @property-read Sale $sale
 * @property-read Sale|null $exchangeSale
 * @property-read RegisterSession $session
 * @property-read User $user
 * @property-read User $seller
 * @property-read Collection<int, ReturnLine> $lines
 * @property-read Collection<int, Payment> $payments
 * @property-read Invoice|null $creditNote
 */
class SaleReturn extends Model
{
    protected $table = 'returns';

    /**
     * Il codice contiene l'id, che si conosce solo dopo l'inserimento: fino ad
     * allora c'è un segnaposto. La transazione la apre ReturnService.
     */
    protected static function booted(): void
    {
        static::creating(function (SaleReturn $return): void {
            $return->code = 'tmp-'.Str::random(16);
        });

        static::created(function (SaleReturn $return): void {
            $return->code = ScanCode::make(ScanCode::RETURN, $return->id);
            $return->saveQuietly();
        });

        $refuse = fn () => throw new LogicException('Un reso registrato non si modifica e non si elimina.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sale_id' => 'integer',
            'register_session_id' => 'integer',
            'user_id' => 'integer',
            'seller_id' => 'integer',
            'outcome' => ReturnOutcome::class,
            'exchange_sale_id' => 'integer',
            'total_cents' => 'integer',
            'returned_at' => 'immutable_datetime',
        ];
    }

    /**
     * Quanto è uscito davvero dal cassetto o dal POS, come numero positivo.
     */
    public function refundedCents(PaymentMethod $method): int
    {
        return -(int) $this->payments->where('method', $method)->where('exchanged', false)->sum('amount_cents');
    }

    /**
     * Di quanto la nuova vendita supera il reso: positivo se il cliente paga,
     * negativo se riceve. Senza cambio è tutto da rendere.
     */
    public function differenceCents(): int
    {
        return ($this->exchangeSale->total_cents ?? 0) - $this->total_cents;
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function exchangeSale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'exchange_sale_id');
    }

    /**
     * @return BelongsTo<RegisterSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(RegisterSession::class, 'register_session_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * @return HasMany<ReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ReturnLine::class, 'return_id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'return_id');
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function creditNote(): HasOne
    {
        return $this->hasOne(Invoice::class, 'return_id')->where('type', InvoiceType::CreditNote);
    }
}
