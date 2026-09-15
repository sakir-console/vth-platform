<?php

namespace App\Modules\Institute\Models;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $institute_id
 * @property FeatureKey $feature_key
 * @property bool $enabled
 * @property string|null $reason
 * @property string $changed_by_user_id
 * @property Carbon $changed_at
 * @property int $version
 */
class InstituteFeatureState extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'feature_key' => FeatureKey::class,
            'enabled' => 'boolean',
            'changed_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Institute, $this> */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
