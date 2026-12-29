<?php

namespace App\Http\Requests;

use App\Support\InvoiceFields;
use App\Support\MailboxSettings;
use App\Support\ShopSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class MailboxRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(InvoiceFields::tidy($this->only(['host', 'from', 'username'])));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'host' => ['bail', 'required', 'string', 'max:255', 'regex:/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i'],
            'port' => ['bail', 'required', 'integer', 'between:1,65535'],
            'encryption' => ['bail', 'required', Rule::in(MailboxSettings::ENCRYPTIONS)],
            'username' => ['bail', 'nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'from' => ['bail', 'required', 'string', 'email:rfc', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'host.required' => 'Scrivi il server, per esempio smtp.esempio.it.',
            'host.regex' => 'Scrivi solo il nome del server, per esempio smtp.esempio.it.',
            'port.*' => 'La porta è un numero: di solito 587 o 465.',
            'encryption.*' => 'Scegli la protezione.',
            'from.required' => 'Scrivi l\'indirizzo della casella.',
            'from.email' => 'Email non valida: per esempio negozio@esempio.it.',
        ];
    }

    public function newPassword(): ?string
    {
        // Letta com'è: gli spazi possono farne parte.
        $password = $this->input('password');

        return is_string($password) && $password !== '' ? $password : null;
    }

    /**
     * Cambiando server, protezione o utente la password va riscritta: quella
     * salvata non deve partire verso un server diverso dal suo.
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('username') === null || $this->newPassword() !== null) {
                return;
            }

            $saved = app(ShopSettings::class)->mailbox();
            $same = $saved->host === $this->input('host')
                && $saved->username === $this->input('username')
                && $saved->encryption === $this->input('encryption');

            if ($saved->password === null) {
                $validator->errors()->add('password', 'Scrivi la password della casella.');
            } elseif (! $same) {
                $validator->errors()->add('password', 'Hai cambiato server, protezione o nome utente: scrivi di nuovo la password.');
            }
        }];
    }
}
