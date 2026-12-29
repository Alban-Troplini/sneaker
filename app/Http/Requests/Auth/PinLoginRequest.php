<?php

namespace App\Http\Requests\Auth;

use App\Models\Register;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PinLoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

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
        return ['register_id.*' => 'Questa cassa non è più attiva: scegline un\'altra.'];
    }

    /**
     * Restituisce l'utente se il PIN è giusto.
     *
     * Il limite è per persona e non per dispositivo: un PIN ha poche
     * combinazioni e non si deve poter provare da più postazioni.
     *
     * @throws ValidationException
     */
    public function authenticate(): User
    {
        $key = 'pin:'.$this->integer('user_id');

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'pin' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        // Si conta prima di controllare, così richieste contemporanee non superano il limite.
        RateLimiter::hit($key);

        $user = User::query()
            ->where('active', true)
            ->whereNotNull('pin_hash')
            ->find($this->integer('user_id'));

        if ($user === null || ! Hash::check($this->string('pin')->toString(), (string) $user->pin_hash)) {
            throw ValidationException::withMessages(['pin' => 'Il PIN non è corretto.']);
        }

        RateLimiter::clear($key);

        return $user;
    }
}
