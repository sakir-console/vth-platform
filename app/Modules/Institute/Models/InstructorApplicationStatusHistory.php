<?php

namespace App\Modules\Institute\Models;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only instructor application lifecycle record.
 *
 * @property string $id
 * @property string $application_id
 * @property InstructorApplicationStatus|null $from_status
 * @property InstructorApplicationStatus $to_status
 * @property string $actor_user_id
 * @property ApplicationActorRole $actor_role
 * @property string|null $applicant_visible_note
 * @property string|null $internal_note
 * @property Carbon $created_at
 */
class InstructorApplicationStatusHistory extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'from_status' => InstructorApplicationStatus::class,
            'to_status' => InstructorApplicationStatus::class,
            'actor_role' => ApplicationActorRole::class,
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
