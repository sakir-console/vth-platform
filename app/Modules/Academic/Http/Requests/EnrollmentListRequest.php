<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\ClassSection;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Academic\Models\StudentEnrollmentEvent;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Http\Requests\ListRequest;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Enrollment lists for Institute Admins (institute.enrollments.view): a
 * section roster (live or ended), students of the institute without a live
 * enrollment in a session, and one enrollment's history. Paginated.
 */
final class EnrollmentListRequest extends ListRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteEnrollmentsView);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['live', 'ended'])],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['status' => __('academics.fields.status'), 'q' => __('academics.fields.q')];
    }

    /**
     * @return Builder<StudentEnrollment>
     */
    public function sectionEnrollments(ClassSection $section): Builder
    {
        $query = StudentEnrollment::query()->where('class_section_id', $section->id)->with('student.identities');

        return ($this->validated('status') ?? 'live') === 'live'
            ? $query->whereIn('status', EnrollmentStatus::liveValues())
                ->orderByRaw('roll_number is null')
                ->orderByRaw('char_length(roll_number)')
                ->orderBy('roll_number')
                ->orderBy('id')
            : $query->whereNotIn('status', EnrollmentStatus::liveValues())->orderByDesc('ended_at')->orderByDesc('id');
    }

    /**
     * Active Student members without a planned or active enrollment in the session.
     *
     * @return Builder<InstituteMembership>
     */
    public function unenrolled(AcademicSession $session): Builder
    {
        $query = InstituteMembership::query()
            ->where('institute_id', $session->institute_id)
            ->where('status', MembershipStatus::Active)
            ->whereHas('roles', fn (Builder $roles) => $roles->where('key', RoleKey::Student->value))
            ->whereNotExists(fn ($enrollments) => $enrollments->selectRaw('1')
                ->from('student_enrollments')
                ->whereColumn('student_enrollments.membership_id', 'institute_memberships.id')
                ->where('student_enrollments.academic_session_id', $session->id)
                ->whereIn('student_enrollments.status', EnrollmentStatus::liveValues()))
            ->with('user.identities')
            ->orderBy(User::query()->select('display_name')->whereColumn('users.id', 'institute_memberships.user_id'))
            ->orderBy('id');

        if (($term = $this->validated('q')) !== null) {
            $like = $this->likeTerm((string) $term);
            $query->whereHas('user', fn (Builder $user) => $user->where('display_name', 'like', $like)
                ->orWhereHas('identities', fn (Builder $identity) => $identity->where('type', IdentityType::Username)->where('identifier', 'like', $like)));
        }

        return $query;
    }

    /**
     * @return Builder<StudentEnrollmentEvent>
     */
    public function events(StudentEnrollment $enrollment): Builder
    {
        return StudentEnrollmentEvent::query()->where('student_enrollment_id', $enrollment->id)->with('actor')->orderByDesc('occurred_at')->orderByDesc('id');
    }
}
