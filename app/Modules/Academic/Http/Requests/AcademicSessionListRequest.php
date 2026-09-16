<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Http\Requests\ListRequest;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Sessions of the institute in the path, newest first; the active session leads.
 */
final class AcademicSessionListRequest extends ListRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteAcademicStructureView);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', 'nullable', 'string', Rule::enum(AcademicSessionStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['status' => __('academics.fields.status')];
    }

    /**
     * @return Builder<AcademicSession>
     */
    public function sessions(string $instituteId): Builder
    {
        $status = $this->validated('status');

        return AcademicSession::query()
            ->where('institute_id', $instituteId)
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderByRaw("case when status = 'active' then 0 else 1 end")
            ->orderByDesc('starts_on')
            ->orderByDesc('id');
    }
}
