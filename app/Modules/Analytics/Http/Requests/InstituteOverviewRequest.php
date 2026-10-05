<?php

namespace App\Modules\Analytics\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * O1: the Institute Admin's learning overview (spec §4.2, §7.4):
 * `institute.learning_overview.view`, then
 * `institute.academic_structure.view` (the overview reads the institute's
 * classes, D-139). Aggregates only, so API tokens with `institute:read`
 * may read it. No query key at all.
 */
final class InstituteOverviewRequest extends FormRequest
{
    use AllowsQueryKeys;
    use AuthorizesPhase5Access;

    public function authorize(): bool
    {
        return $this->authorizePhase5(PermissionKey::InstituteLearningOverviewView, PermissionKey::InstituteAcademicStructureView);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return $this->queryKeyChecks();
    }

    /**
     * @return list<string>
     */
    protected function allowedQueryKeys(): array
    {
        return [];
    }
}
