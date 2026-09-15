<?php

namespace App\Modules\Institute\Models;

use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\MembershipStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $institute_id
 * @property string $user_id
 * @property MembershipStatus $status
 * @property string $source
 * @property string|null $source_application_id
 * @property string|null $created_by_user_id
 * @property Carbon|null $activated_at
 * @property Carbon|null $suspended_at
 * @property Carbon|null $revoked_at
 * @property string|null $status_reason
 */
class InstituteMembership extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'activated_at' => 'datetime',
            'suspended_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Institute, $this> */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'institute_membership_roles', 'membership_id', 'role_id')
            ->withPivot(['granted_by_user_id', 'granted_at']);
    }
}
