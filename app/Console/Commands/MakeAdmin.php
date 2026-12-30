<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * La registrazione pubblica non esiste: il primo accesso di una nuova
 * installazione, o il recupero di un accesso perso, passa da qui.
 */
#[Signature('app:admin {email : Email dell\'amministratore} {--password : Scrive una password nuova, se quella di prima è persa}')]
#[Description('Crea un amministratore, o rende amministratore un utente esistente')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        $email = Str::lower((string) $this->argument('email'));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->components->error('L\'email non è valida.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first() ?? new User(['email' => $email]);

        if (! $user->exists) {
            $user->name = text(label: 'Nome', required: true);
        }

        if ($user->password === null || $this->option('password')) {
            $user->password = password(
                label: 'Password',
                required: true,
                validate: ['password' => [Password::default()]],
            );
        }

        $user->role_id = Role::named(Role::ADMIN)->id;
        $user->active = true;
        $user->save();

        $this->components->info("{$user->name} è amministratore.");

        return self::SUCCESS;
    }
}
