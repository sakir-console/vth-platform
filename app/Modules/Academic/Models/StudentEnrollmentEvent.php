<?php

namespace App\Modules\Academic\Models;

use App\Modules\Academic\Enums\EnrollmentEventType;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only history of one enrollment.
 *
 * @property string $id
 * @property string $student_enrollment_id
 * @property EnrollmentEventType $event
 * @property string|null $from_status
 * @property string|null $to_status
 * @property string|null $from_roll_number
 * @property string|null $to_roll_number
 * @property string|null $related_enrollment_id
 * @property string $actor_user_id
 * @property Carbon $occurred_at
 */
class StudentEnrollmentEvent extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'event' => EnrollmentEventType::class,
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
