<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\StudentApplication;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Student application and guardian link queues of the institute in the path.
 * The route name selects the list; "open" (applications) and "pending"
 * (links) are the defaults.
 */
final class InstituteStudentListRequest extends ListRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize($this->isLinks() ? PermissionKey::InstituteGuardianLinksView : PermissionKey::InstituteStudentApplicationsView);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $statuses = $this->isLinks()
            ? ['pending', ...array_map(fn (GuardianLinkStatus $status) => $status->value, GuardianLinkStatus::cases())]
            : ['open', ...array_map(fn (StudentApplicationStatus $status) => $status->value, StudentApplicationStatus::cases())];

        return [
            ...parent::rules(),
            'status' => ['sometimes', 'nullable', 'string', Rule::in($statuses)],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['status' => __('guardians.fields.status'), 'q' => __('guardians.fields.q')];
    }

    /**
     * @return Builder<StudentApplication>
     */
    public function applications(string $instituteId): Builder
    {
        $filters = $this->validated();
        $status = $filters['status'] ?? 'open';
        $query = StudentApplication::query()->where('institute_id', $instituteId)->with(['applicant.identities', 'institute']);

        $status === 'open'
            ? $query->whereIn('status', StudentApplicationStatus::open())->orderBy('last_submitted_at')->orderBy('id')
            : $query->where('status', $status)->orderByDesc('updated_at')->orderByDesc('id');

        if (($filters['q'] ?? null) !== null) {
            $term = $this->likeTerm((string) $filters['q']);
            $query->where(fn (Builder $search) => $search->where('student_display_name', 'like', $term)
                ->orWhereHas('applicant', fn (Builder $applicant) => $applicant->where('display_name', 'like', $term)));
        }

        return $query;
    }

    /**
     * @return Builder<GuardianStudentLink>
     */
    public function links(string $instituteId): Builder
    {
        $filters = $this->validated();
        $status = $filters['status'] ?? 'pending';
        $query = GuardianStudentLink::query()->where('institute_id', $instituteId)->with(['guardian.identities', 'student.identities']);

        $status === 'pending'
            ? $query->whereIn('status', [GuardianLinkStatus::PendingVerification, GuardianLinkStatus::PendingGuardianAcceptance])->orderBy('created_at')->orderBy('id')
            : $query->where('status', $status)->orderByDesc('updated_at')->orderByDesc('id');

        if (($filters['q'] ?? null) !== null) {
            $term = $this->likeTerm((string) $filters['q']);
            $query->where(fn (Builder $search) => $search->where('requested_student_username', 'like', $term)
                ->orWhereHas('guardian', fn (Builder $guardian) => $guardian->where('display_name', 'like', $term))
                ->orWhereHas('student', fn (Builder $student) => $student->where('display_name', 'like', $term)));
        }

        return $query;
    }

    private function isLinks(): bool
    {
        return str_contains((string) $this->route()?->getName(), 'guardian-links');
    }
}
