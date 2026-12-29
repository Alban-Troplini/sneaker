<?php

namespace App\Models;

use App\Enums\EmailStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un invio di una fattura per email: ogni reinvio è una riga nuova. Lo scrivono
 * solo InvoiceMailService e il lavoro in coda SendInvoiceEmail.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $recipient
 * @property EmailStatus $status
 * @property CarbonImmutable|null $sent_at
 * @property string|null $error perché non è partita, o perché sta ancora aspettando
 * @property int $user_id
 * @property CarbonImmutable $created_at
 * @property-read Invoice $invoice
 * @property-read User $user
 */
class EmailLog extends Model
{
    /** Oltre questi minuti, un'email in attesa va controllata. */
    public const LATE_MINUTES = 10;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'status' => EmailStatus::class,
            'sent_at' => 'immutable_datetime',
            'user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
