<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * S1, S2: the child's own class checks (spec §4.2, §7.4):
 * `institute.assessments.take` (403, or 403 institute.feature_disabled +
 * `feature: assessments`), then StudentAssessmentScope (404). No query key
 * at all.
 */
final class StudentAssessmentReadRequest extends FormRequest
{
    use AllowsQueryKeys;
    use AuthorizesPhase5Access;

    public function authorize(): bool
    {
        return $this->authorizePhase5(PermissionKey::InstituteAssessmentsTake);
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
