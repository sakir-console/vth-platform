<?php

namespace App\Modules\Academic\Support;

use App\Modules\Academic\Enums\EnrollmentEventType;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Academic\Models\StudentEnrollmentEvent;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Appends enrollment history rows. Previous roll numbers and statuses are
 * kept here; the rows are never updated or deleted.
 */
final class EnrollmentHistory
{
    public static function record(
        StudentEnrollment $enrollment,
        EnrollmentEventType $event,
        User $actor,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?string $fromRoll = null,
        ?string $toRoll = null,
        ?string $relatedEnrollmentId = null,
    ): void {
        $row = new StudentEnrollmentEvent;
        $row->forceFill([
            'student_enrollment_id' => $enrollment->id,
            'event' => $event,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'from_roll_number' => $fromRoll,
            'to_roll_number' => $toRoll,
            'related_enrollment_id' => $relatedEnrollmentId,
            'actor_user_id' => $actor->id,
            'occurred_at' => now(),
        ])->save();
    }

    /**
     * One event per enrollment for a bulk change (activation or closure).
     *
     * @param  list<array{id: string, roll_number: string|null}>  $enrollments
     */
    public static function recordMany(array $enrollments, EnrollmentEventType $event, User $actor, string $fromStatus, string $toStatus, Carbon $at): void
    {
        foreach (array_chunk($enrollments, 500) as $chunk) {
            DB::table('student_enrollment_events')->insert(array_map(fn (array $enrollment): array => [
                'id' => strtolower((string) Str::ulid()),
                'student_enrollment_id' => $enrollment['id'],
                'event' => $event->value,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'from_roll_number' => $enrollment['roll_number'],
                'to_roll_number' => $enrollment['roll_number'],
                'related_enrollment_id' => null,
                'actor_user_id' => $actor->id,
                'occurred_at' => $at,
            ], $chunk));
        }
    }
}
