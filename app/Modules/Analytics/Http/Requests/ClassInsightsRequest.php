<?php

namespace App\Modules\Analytics\Http\Requests;

use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\Assessment\Http\Requests\Concerns\AuthorizesPhase5Access;
use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * T1 and T2: the teacher's class insights of one assignment and the page
 * of one child (spec §4.2, §7.4). Named children's learning data, so they
 * are served to the signed-in browser only (D-233: an API token answers 403
 * auth.forbidden before any permission check); then
 * `institute.class_insights.view` and `institute.assigned_classes.view`
 * (403, or 403 institute.feature_disabled + `feature`). No query key at
 * all: any key, `sort` and `order` included, answers 422 `prohibited`.
 */
final class ClassInsightsRequest extends FormRequest
{
    use AllowsQueryKeys;
    use AuthorizesPhase5Access;

    public function authorize(): bool
    {
        return $this->authorizePhase5(PermissionKey::InstituteClassInsightsView, PermissionKey::InstituteAssignedClassesView, browserOnly: true);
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
