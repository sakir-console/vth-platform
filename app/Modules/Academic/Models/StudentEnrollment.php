<?php

namespace App\Modules\Academic\Models;

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $institute_id
 * @property string $academic_session_id
 * @property string $session_class_id
 * @property string $class_section_id
 * @property string $membership_id
 * @property string $student_user_id
 * @property string|null $roll_number
 * @property EnrollmentStatus $status
 * @property Carbon $enrolled_on
 * @property Carbon|null $activated_at
 * @property Carbon|null $ended_at
 * @property string|null $end_reason
 * @property string|null $previous_enrollment_id
 * @property string $created_by_user_id
 * @property string|null $ended_by_user_id
 * @property int $version
 */
class StudentEnrollment extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'enrolled_on' => 'date',
            'activated_at' => 'datetime',
            'ended_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<ClassSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    /** @return BelongsTo<SessionClass, $this> */
    public function sessionClass(): BelongsTo
    {
        return $this->belongsTo(SessionClass::class);
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    /** @return BelongsTo<InstituteMembership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(InstituteMembership::class);
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_user_id');
    }

    /** @return HasMany<StudentEnrollmentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(StudentEnrollmentEvent::class);
    }
}
