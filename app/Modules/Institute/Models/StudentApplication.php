<?php

namespace App\Modules\Institute\Models;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\GuardianRelationship;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A guardian's application to enrol a child at an institute.
 *
 * @property string $id
 * @property string $applicant_user_id
 * @property string $institute_id
 * @property StudentApplicationStatus $status
 * @property string $student_display_name
 * @property string $student_name_key
 * @property GuardianRelationship $relationship
 * @property string|null $applicant_message
 * @property string $submission_key
 * @property Carbon|null $declaration_accepted_at
 * @property int $submission_count
 * @property Carbon|null $first_submitted_at
 * @property Carbon|null $last_submitted_at
 * @property Carbon|null $decided_at
 * @property string|null $decided_by_user_id
 * @property Carbon|null $withdrawn_at
 * @property string|null $student_user_id
 * @property string|null $membership_id
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class StudentApplication extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'status' => StudentApplicationStatus::class,
            'relationship' => GuardianRelationship::class,
            'declaration_accepted_at' => 'datetime',
            'submission_count' => 'integer',
            'first_submitted_at' => 'datetime',
            'last_submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /**
     * Normalised name used only for reviewer duplicate warnings; names are never unique.
     */
    public static function nameKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', \Normalizer::normalize($name, \Normalizer::FORM_KC) ?: $name)));
    }

    /** @return BelongsTo<User, $this> */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_user_id');
    }

    /** @return BelongsTo<Institute, $this> */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class)->withTrashed();
    }

    /** @return HasMany<StudentApplicationStatusHistory, $this> */
    public function histories(): HasMany
    {
        return $this->hasMany(StudentApplicationStatusHistory::class, 'application_id');
    }

    /** @return HasOne<GuardianStudentLink, $this> */
    public function link(): HasOne
    {
        return $this->hasOne(GuardianStudentLink::class, 'source_student_application_id');
    }
}
