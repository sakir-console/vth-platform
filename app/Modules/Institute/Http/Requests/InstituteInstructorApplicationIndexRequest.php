<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Models\InstructorApplication;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Instructor applications of the institute in the path. Open applications
 * are listed first-come first-served; other statuses newest first.
 */
final class InstituteInstructorApplicationIndexRequest extends ListRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteInstructorApplicationsView);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['open', ...array_map(fn (InstructorApplicationStatus $status) => $status->value, InstructorApplicationStatus::cases())])],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['status' => __('instructors.fields.status'), 'q' => __('instructors.fields.q')];
    }

    /**
     * @return Builder<InstructorApplication>
     */
    public function filteredQuery(string $instituteId): Builder
    {
        $filters = $this->validated();
        $status = $filters['status'] ?? 'open';
        $query = InstructorApplication::query()->where('institute_id', $instituteId)->with(['applicant.identities', 'institute']);

        $status === 'open'
            ? $query->whereIn('status', InstructorApplicationStatus::open())->orderBy('last_submitted_at')->orderBy('id')
            : $query->where('status', $status)->orderByDesc('updated_at')->orderByDesc('id');

        if (($filters['q'] ?? null) !== null) {
            $query->whereHas('applicant', fn (Builder $applicant) => $applicant->where('display_name', 'like', $this->likeTerm((string) $filters['q'])));
        }

        return $query;
    }
}
