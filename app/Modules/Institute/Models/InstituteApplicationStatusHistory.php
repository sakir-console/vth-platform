<?php

namespace App\Modules\Institute\Models;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only lifecycle record.
 *
 * @property string $id
 * @property string $application_id
 * @property ApplicationStatus|null $from_status
 * @property ApplicationStatus $to_status
 * @property string $actor_user_id
 * @property ApplicationActorRole $actor_role
 * @property string|null $applicant_visible_note
 * @property string|null $internal_note
 * @property array<string, mixed>|null $snapshot
 * @property Carbon $created_at
 */
class InstituteApplicationStatusHistory extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'from_status' => ApplicationStatus::class,
            'to_status' => ApplicationStatus::class,
            'actor_role' => ApplicationActorRole::class,
            'snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Application history is append-only.'));
        static::deleting(fn () => throw new LogicException('Application history is append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
