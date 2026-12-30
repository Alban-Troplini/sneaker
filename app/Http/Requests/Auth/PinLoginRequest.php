<?php

namespace App\Http\Requests\Auth;

use App\Models\Register;
use App\Models\User;
use App\Support\Languages;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PinLoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    /** Quanto si aspetta dopo 5, 10 e 15 errori; poi sempre l'ultimo. */
    private const LOCK_SECONDS = [60, 300, 900];

    /** Dopo un giorno senza accessi riusciti gli errori si dimenticano. */
    private const FORGET_SECONDS = 86400;

    /**
     * Gli errori nella lingua che la pagina sta mostrando: quella della persona.
     */
    protected function prepareForValidation(): void
    {
        $person = Languages::chosen($this) === null ? User::query()->find($this->integer('user_id')) : null;

        if ($person !== null) {
            App::setLocale($person->preferredLocale());
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer'],
            'pin' => ['required', 'string', 'digits_between:4,6'],
            // Facoltativa: si può scegliere anche dopo, dalla cassa.
            'register_id' => ['bail', 'nullable', 'integer', Rule::exists(Register::class, 'id')->where('active', true)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['register_id.*' => __('Questa cassa non è più attiva: scegline un\'altra.')];
    }

    /**
     * Restituisce l'utente se il PIN è giusto.
     *
     * Il limite è per persona e non per dispositivo: un PIN ha poche
     * combinazioni e non si deve poter provare da più postazioni. Ogni cinque
     * errori l'attesa si allunga, così in una notte se ne provano poche decine.
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $id = $this->integer('user_id');
        $this->ensureIsNotLocked($id);

        // Si conta prima di controllare, così richieste contemporanee non superano il limite.
        $attempts = RateLimiter::hit(self::attemptsKey($id), self::FORGET_SECONDS);

        if ($attempts % self::MAX_ATTEMPTS === 0) {
            $step = intdiv($attempts, self::MAX_ATTEMPTS) - 1;
            RateLimiter::hit(self::lockKey($id), self::LOCK_SECONDS[$step] ?? max(self::LOCK_SECONDS));
        } else {
            $this->ensureIsNotLocked($id);
        }

        $user = User::query()
            ->where('active', true)
            ->whereNotNull('pin_hash')
            ->find($id);

        if ($user === null || ! Hash::check($this->string('pin')->toString(), (string) $user->pin_hash)) {
            throw ValidationException::withMessages(['pin' => __('Il PIN non è corretto.')]);
        }

        self::unlock($id);

        return $user;
    }

    /**
     * Dimentica gli errori: dopo un accesso riuscito o un PIN nuovo.
     */
    public static function unlock(int $userId): void
    {
        RateLimiter::clear(self::attemptsKey($userId));
        RateLimiter::clear(self::lockKey($userId));
    }

    private function ensureIsNotLocked(int $id): void
    {
        if (RateLimiter::tooManyAttempts(self::lockKey($id), 1)) {
            throw ValidationException::withMessages([
                'pin' => __('auth.throttle', ['seconds' => RateLimiter::availableIn(self::lockKey($id))]),
            ]);
        }
    }

    private static function attemptsKey(int $id): string
    {
        return "pin:{$id}";
    }

    private static function lockKey(int $id): string
    {
        return "pin-lock:{$id}";
    }
}
