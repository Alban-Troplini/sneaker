<?php

namespace App\Models;

use App\Enums\InvoiceType;
use App\Enums\PaymentMethod;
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
 * Una vendita incassata. La crea solo SaleService, già con righe, pagamenti e
 * movimenti: poi non si modifica e non si elimina.
 *
 * @property int $id
 * @property string $code per esempio S00000451, è anche il QR della ricevuta
 * @property string $client_uuid nasce nella pagina: la stessa richiesta non vende due volte
 * @property int $register_session_id
 * @property int $user_id chi ha venduto
 * @property int $total_cents
 * @property int|null $cash_received_cents i contanti dati dal cliente, resto compreso
 * @property CarbonImmutable $sold_at
 * @property-read RegisterSession $session
 * @property-read User $user
 * @property-read Collection<int, SaleLine> $lines
 * @property-read Collection<int, Payment> $payments
 * @property-read Invoice|null $invoice la fattura, non le note di credito
 */
class Sale extends Model
{
    /**
     * Il codice contiene l'id, che si conosce solo dopo l'inserimento: fino ad
     * allora c'è un segnaposto. La transazione la apre SaleService.
     */
    protected static function booted(): void
    {
        static::creating(function (Sale $sale): void {
            $sale->code = 'tmp-'.Str::random(16);
        });

        static::created(function (Sale $sale): void {
            $sale->code = ScanCode::make(ScanCode::SALE, $sale->id);
            $sale->saveQuietly();
        });

        $refuse = fn () => throw new LogicException('Una vendita non si modifica e non si elimina.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'register_session_id' => 'integer',
            'user_id' => 'integer',
            'total_cents' => 'integer',
            'cash_received_cents' => 'integer',
            'sold_at' => 'immutable_datetime',
        ];
    }

    public function changeCents(): int
    {
        return $this->cash_received_cents === null
            ? 0
            : $this->cash_received_cents - $this->paidCents(PaymentMethod::Cash);
    }

    public function paidCents(PaymentMethod $method): int
    {
        return (int) $this->payments->where('method', $method)->sum('amount_cents');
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
     * @return HasMany<SaleLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->where('type', InvoiceType::Invoice);
    }
}
