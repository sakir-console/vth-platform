<?php

namespace App\Modules\Institute\Models;

use App\Modules\IdentityAccess\Models\Permission;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $membership_id
 * @property string $permission_id
 * @property string $granted_by_user_id
 * @property Carbon $granted_at
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_by_user_id
 */
class MembershipPermissionGrant extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'granted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<InstituteMembership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(InstituteMembership::class);
    }

    /** @return BelongsTo<Permission, $this> */
    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }

    /** @return BelongsTo<User, $this> */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_user_id');
    }
}
