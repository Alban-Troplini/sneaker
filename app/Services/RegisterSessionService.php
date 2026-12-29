<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Exceptions\RegisterUnavailable;
use App\Exceptions\TillRefused;
use App\Models\Payment;
use App\Models\Register;
use App\Models\RegisterSession;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Unico punto che apre e chiude le casse.
 *
 * Aperture, chiusure, vendite e resi bloccano prima la riga della cassa: si
 * mettono in fila, quindi ognuno sta tutto prima o tutto dopo la chiusura.
 */
class RegisterSessionService
{
    /** Se due operazioni si bloccano a vicenda, MySQL ne annulla una: si riprova. */
    private const ATTEMPTS = 3;

    public function open(Register $register, int $openingCents, User $user): RegisterSession
    {
        return DB::transaction(function () use ($register, $openingCents, $user): RegisterSession {
            $current = Register::query()->lockForUpdate()->findOrFail($register->id);

            if (! $current->active) {
                throw new RegisterUnavailable("{$current->name} è disattivata: scegli un'altra cassa.");
            }

            $open = $this->current($current, lock: true);

            if ($open !== null) {
                throw new TillRefused("{$current->name} è già aperta: l'ha aperta {$open->opener->name} alle {$open->opened_at->format('H:i')} con un fondo di ".Money::format($open->opening_cents).'.');
            }

            $session = (new RegisterSession)->forceFill([
                'register_id' => $current->id,
                'opened_by' => $user->id,
                'opened_at' => now(),
                'opening_cents' => $openingCents,
            ]);
            $session->save();

            return $session;
        }, self::ATTEMPTS);
    }

    /**
     * @param  int  $shownCents  i contanti attesi che vedeva chi ha contato: se
     *                           intanto è arrivata una vendita o un reso, la conta va rifatta
     */
    public function close(RegisterSession $session, int $countedCents, int $shownCents, User $user): RegisterSession
    {
        return DB::transaction(function () use ($session, $countedCents, $shownCents, $user): RegisterSession {
            $register = Register::query()->lockForUpdate()->findOrFail($session->register_id);
            $current = RegisterSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($current->closed_at !== null) {
                // La stessa richiesta ripetuta, per esempio dopo un errore di rete.
                if ($current->closed_by === $user->id && $current->counted_cents === $countedCents) {
                    return $current;
                }

                throw new TillRefused("{$register->name} è già stata chiusa da {$current->closer?->name} alle {$current->closed_at->format('H:i')}.");
            }

            $expected = $this->expectedCents($current, lock: true);

            if ($expected !== $shownCents) {
                throw new TillRefused('Nel frattempo è stata registrata una vendita o un reso: ora gli attesi sono '.Money::format($expected).'. Ricontrolla i contanti e chiudi di nuovo.', changed: true);
            }

            $current->forceFill([
                'closed_by' => $user->id,
                'closed_at' => now(),
                'counted_cents' => $countedCents,
                'expected_cents' => $expected,
            ])->save();

            return $current;
        }, self::ATTEMPTS);
    }

    /**
     * L'apertura in corso. Con `lock` legge il valore di adesso, anche dentro
     * una transazione cominciata prima.
     */
    public function current(Register $register, bool $lock = false): ?RegisterSession
    {
        return RegisterSession::query()
            ->open()
            ->where('register_id', $register->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    /**
     * I contanti che devono esserci nel cassetto: fondo più contanti incassati,
     * meno quelli rimborsati. La parte coperta da un cambio si annulla da sola.
     */
    public function expectedCents(RegisterSession $session, bool $lock = false): int
    {
        return $session->opening_cents + (int) Payment::query()
            ->where('register_session_id', $session->id)
            ->where('method', PaymentMethod::Cash)
            ->when($lock, fn ($query) => $query->sharedLock())
            ->sum('amount_cents');
    }
}
