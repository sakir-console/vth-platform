<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Http\Requests\ListRequest;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Assignments of a session and the instructors who can take them, for
 * Institute Admins (institute.instructor_assignments.view).
 */
final class InstructorAssignmentListRequest extends ListRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteInstructorAssignmentsView);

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
            'class_section_id' => ['sometimes', 'nullable', 'string', 'ulid'],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => __('academics.fields.status'),
            'class_section_id' => __('academics.fields.class_section_id'),
            'q' => __('academics.fields.q'),
        ];
    }

    /**
     * @return Builder<InstructorAssignment>
     */
    public function assignments(AcademicSession $session): Builder
    {
        $section = $this->validated('class_section_id');

        $query = InstructorAssignment::query()
            ->where('academic_session_id', $session->id)
            ->when($section !== null, fn (Builder $scoped) => $scoped->where('class_section_id', strtolower((string) $section)))
            ->with(['section', 'classSubject.subject', 'instructor']);

        return ($this->validated('status') ?? 'live') === 'live'
            ? $query->whereIn('status', InstructorAssignmentStatus::liveValues())->orderBy('class_section_id')->orderBy('id')
            : $query->whereNotIn('status', InstructorAssignmentStatus::liveValues())->orderByDesc('ended_at')->orderByDesc('id');
    }

    /**
     * Active Instructor members of the institute.
     *
     * @return Builder<InstituteMembership>
     */
    public function assignable(AcademicSession $session): Builder
    {
        $query = InstituteMembership::query()
            ->where('institute_id', $session->institute_id)
            ->where('status', MembershipStatus::Active)
            ->whereHas('roles', fn (Builder $roles) => $roles->where('key', RoleKey::Instructor->value))
            ->with('user')
            ->orderBy(User::query()->select('display_name')->whereColumn('users.id', 'institute_memberships.user_id'))
            ->orderBy('id');

        if (($term = $this->validated('q')) !== null) {
            $like = $this->likeTerm((string) $term);
            $query->whereHas('user', fn (Builder $user) => $user->where('display_name', 'like', $like));
        }

        return $query;
    }
}
