<?php

namespace App\Models;

use App\Enums\Permission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property list<string> $permissions
 */
#[Fillable(['name', 'permissions'])]
class Role extends Model
{
    public const ADMIN = 'admin';

    public const SELLER = 'venditore';

    /** Vale come "tutti i permessi", compresi quelli aggiunti nelle prossime tappe. */
    public const ALL_PERMISSIONS = '*';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'permissions' => 'array',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function named(string $name): self
    {
        return self::query()->where('name', $name)->firstOrFail();
    }

    public function isAdmin(): bool
    {
        return $this->name === self::ADMIN;
    }

    public function allows(Permission $permission): bool
    {
        return in_array(self::ALL_PERMISSIONS, $this->permissions, true)
            || in_array($permission->value, $this->permissions, true);
    }
}
