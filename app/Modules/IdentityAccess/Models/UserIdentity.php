<?php

namespace App\Modules\IdentityAccess\Models;

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property IdentityType $type
 * @property string $identifier
 * @property Carbon|null $verified_at
 * @property bool $is_primary
 */
class UserIdentity extends Model
{
    use HasUlids;

    /** @var list<string> */
    protected $fillable = ['type', 'identifier', 'verified_at', 'is_primary'];

    /** @var list<string> */
    protected $hidden = ['identifier'];

    protected function casts(): array
    {
        return [
            'type' => IdentityType::class,
            'verified_at' => 'datetime',
            'is_primary' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function normalized(): NormalizedIdentifier
    {
        return new NormalizedIdentifier($this->type, $this->identifier);
    }
}
