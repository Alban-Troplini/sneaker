<?php

namespace App\Http\Requests\Users;

use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Creazione e modifica di un utente.
 *
 * L'amministratore ha sempre email e password; il venditore ha sempre un PIN.
 * In modifica, password e PIN vuoti restano quelli di prima.
 */
class UserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->editedUser();
        $isAdmin = Role::query()->find($this->integer('role_id'))?->isAdmin() ?? false;
        $hasPassword = $user?->password !== null;
        $hasPin = $user?->pin_hash !== null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'role_id' => ['required', 'integer', Rule::exists(Role::class, 'id')],
            'email' => [
                Rule::requiredIf($isAdmin || $hasPassword || $this->filled('password')),
                'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($user?->id),
            ],
            'password' => [
                Rule::requiredIf($isAdmin && ! $hasPassword),
                'nullable',
                'string',
                Password::default(),
            ],
            'pin' => [
                Rule::requiredIf(! $isAdmin && ! $hasPin),
                'nullable',
                'string',
                'digits_between:4,6',
            ],
            'active' => ['required', 'boolean'],
        ];
    }

    /**
     * Chi modifica sé stesso non può togliersi l'accesso: così resta
     * sempre almeno un amministratore attivo.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->editedUser();

                if ($user === null || ! $user->is($this->user())) {
                    return;
                }

                if ($this->integer('role_id') !== $user->role_id) {
                    $validator->errors()->add('role_id', 'Non puoi cambiare il tuo ruolo.');
                }

                if (! $this->boolean('active')) {
                    $validator->errors()->add('active', 'Non puoi disattivare il tuo account.');
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesToSave(): array
    {
        $attributes = [
            'name' => $this->validated('name'),
            'email' => $this->validated('email'),
            'role_id' => $this->integer('role_id'),
            'active' => $this->boolean('active'),
        ];

        if ($this->filled('password')) {
            $attributes['password'] = $this->validated('password');
        }

        if ($this->filled('pin')) {
            $attributes['pin_hash'] = $this->validated('pin');
        }

        return $attributes;
    }

    private function editedUser(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }
}
