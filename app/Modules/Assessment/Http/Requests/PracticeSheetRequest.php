<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * T3: the printable practice sheet of one misconception of the class
 * subject's current catalogue (spec §5.6, §7.2). No child data, so API
 * tokens may read it. `institute.class_insights.view`, then
 * `institute.assigned_classes.view`; no query key at all.
 */
final class PracticeSheetRequest extends FormRequest
{
    use AllowsQueryKeys;
    use AuthorizesPhase5Access;

    public function authorize(): bool
    {
        return $this->authorizePhase5(PermissionKey::InstituteClassInsightsView, PermissionKey::InstituteAssignedClassesView);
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
