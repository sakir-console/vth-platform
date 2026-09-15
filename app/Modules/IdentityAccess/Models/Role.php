<?php

namespace App\Modules\IdentityAccess\Models;

use App\Modules\IdentityAccess\Enums\AccessScope;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property string $id
 * @property string $key
 * @property AccessScope $scope
 * @property bool $is_system
 */
class Role extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'scope' => AccessScope::class,
            'is_system' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }
}
