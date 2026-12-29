<?php

namespace App\Models;

use App\Enums\PrintedDocument;
use App\Enums\PrintStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un PDF mandato alla cartella di stampa. Lo scrive solo PrintService.
 *
 * @property int $id
 * @property int $printer_id
 * @property PrintedDocument $document_type
 * @property int|null $document_id
 * @property string $file_name
 * @property list<array{variant_id: int, qty: int}>|null $labels etichette richieste, per rifare il PDF
 * @property bool $promotion_prices etichette con il prezzo in promozione, se c'è, invece di quello pieno
 * @property PrintStatus $status
 * @property string|null $error perché il file non è arrivato nella cartella
 * @property CarbonImmutable $sent_at
 * @property int $user_id
 * @property CarbonImmutable $created_at
 * @property-read Printer $printer
 * @property-read User $user
 */
class PrintJob extends Model
{
    /** Oltre questi minuti, una stampa in attesa va controllata. */
    public const LATE_MINUTES = 2;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'printer_id' => 'integer',
            'document_type' => PrintedDocument::class,
            'document_id' => 'integer',
            'labels' => 'array',
            'promotion_prices' => 'boolean',
            'status' => PrintStatus::class,
            'sent_at' => 'immutable_datetime',
            'user_id' => 'integer',
        ];
    }

    public function isLate(): bool
    {
        return $this->status === PrintStatus::Pending
            && $this->sent_at->lte(now()->subMinutes(self::LATE_MINUTES));
    }

    public function pages(): int
    {
        if ($this->document_type !== PrintedDocument::Labels) {
            return 1;
        }

        return array_sum(array_column($this->labels ?? [], 'qty'));
    }

    /**
     * @return BelongsTo<Printer, $this>
     */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Le stesse stampe per cui `isLate` è vero.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function late(Builder $query): void
    {
        $query->where('status', PrintStatus::Pending)
            ->where('sent_at', '<=', now()->subMinutes(self::LATE_MINUTES));
    }
}
