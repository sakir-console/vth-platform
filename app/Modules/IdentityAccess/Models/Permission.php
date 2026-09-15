<?php

namespace App\Modules\IdentityAccess\Models;

use App\Modules\IdentityAccess\Enums\AccessScope;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $key
 * @property AccessScope $scope
 */
class Permission extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'scope' => AccessScope::class,
        ];
    }
}
