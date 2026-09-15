<?php

namespace App\Modules\IdentityAccess\Models;

use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * A central account. It holds no role: roles, memberships and contexts are
 * resolved from server-controlled records in later phases.
 *
 * @property string $id
 * @property string|null $display_name
 * @property string|null $password
 * @property string $locale
 * @property AccountStatus $status
 * @property bool $must_change_password
 * @property Carbon|null $password_changed_at
 * @property Carbon|null $temporary_password_expires_at
 * @property Carbon|null $last_login_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUlids;

    /** No "remember me" in V1, so the framework never reads a remember token. */
    protected $rememberTokenName = '';

    /** @var list<string> */
    protected $fillable = [
        'display_name',
        'password',
        'locale',
        'status',
        'must_change_password',
        'password_changed_at',
        'temporary_password_expires_at',
        'last_login_at',
    ];

    /** @var list<string> */
    protected $hidden = ['password'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'locale' => 'bn',
        'status' => 'pending',
        'must_change_password' => false,
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => AccountStatus::class,
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'temporary_password_expires_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /** @return HasMany<UserIdentity, $this> */
    public function identities(): HasMany
    {
        return $this->hasMany(UserIdentity::class);
    }

    /** @return HasMany<LoginHistory, $this> */
    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    public function primaryIdentity(IdentityType $type): ?UserIdentity
    {
        return $this->identities->first(fn (UserIdentity $identity) => $identity->type === $type && $identity->is_primary);
    }

    public function temporaryPasswordExpired(): bool
    {
        return $this->must_change_password
            && $this->temporary_password_expires_at !== null
            && $this->temporary_password_expires_at->isPast();
    }
}
