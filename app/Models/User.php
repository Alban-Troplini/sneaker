<?php

namespace App\Models;

use App\Enums\Permission;
use App\Services\ShopMailService;
use App\Support\Languages;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Gli utenti non si eliminano: si disattivano con `active`.
 *
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $password
 * @property string|null $pin_hash
 * @property int $role_id
 * @property bool $active
 * @property string $language la lingua in cui lavora: vedi Languages
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Role $role
 */
#[Fillable(['name', 'email', 'password', 'pin_hash', 'role_id', 'active'])]
#[Hidden(['password', 'pin_hash', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'pin_hash' => 'hashed',
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** Le email che l'app manda a lui. */
    public function preferredLocale(): string
    {
        return Languages::known($this->language) ?? Languages::DEFAULT;
    }

    public function hasPermission(Permission $permission): bool
    {
        return $this->active && $this->role->allows($permission);
    }

    /**
     * Anche questa email parte dalla casella del negozio, quando c'è.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $mail = app(ShopMailService::class);
        $mail->use();

        try {
            $this->notify(new ResetPassword($token));
        } catch (TransportExceptionInterface $exception) {
            throw ValidationException::withMessages(['email' => __('L\'email non è partita. :reason Riprova tra un minuto.', ['reason' => $mail->explain($exception)])]);
        }
    }
}
