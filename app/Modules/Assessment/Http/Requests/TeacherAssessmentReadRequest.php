<?php

namespace App\Modules\Assessment\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * T7, T12, T13 and T14: one class check of the assignment, its results
 * and its paper sheets (spec §4.2, §7.4). The results and the paper sheets
 * name children, so they are served to the signed-in browser only (D-233:
 * an API token answers 403 auth.forbidden before the permission check);
 * T7 has no child data and stays available to tokens. Then
 * `institute.assessments.manage` and `institute.assigned_classes.view`. No
 * query key at all.
 */
final class TeacherAssessmentReadRequest extends FormRequest
{
    use AllowsQueryKeys;
    use AuthorizesPhase5Access;

    private const BROWSER_ONLY = [
        'api.v1.institutes.my-classes.assessments.results.show',
        'api.v1.institutes.my-classes.assessments.paper-sheets.index',
        'api.v1.institutes.my-classes.assessments.paper-sheets.show',
    ];

    public function authorize(): bool
    {
        return $this->authorizePhase5(
            PermissionKey::InstituteAssessmentsManage,
            PermissionKey::InstituteAssignedClassesView,
            in_array($this->route()?->getName(), self::BROWSER_ONLY, true),
        );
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
