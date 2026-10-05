<?php

namespace App\Modules\Analytics\Http\Requests;

use App\Modules\Analytics\Support\GuardianWeeklyQuery;
use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentGuardianChild;
use App\Modules\Learning\Support\LearnerClock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * G1: the guardian's weekly summary of a verified child (spec §4.2, §7.4).
 * The child and the link's institute come from `guardian.child`; the
 * guardian needs `guardian.children.view`. The only query key is `week`, a
 * `Y-m-d` start of one of the selectable weeks (422
 * analytics.validation.week_unavailable otherwise); any other key answers
 * 422 `prohibited` at that key.
 */
final class GuardianWeeklyRequest extends FormRequest
{
    use AllowsQueryKeys;

    public function authorize(): bool
    {
        Gate::authorize(PermissionKey::GuardianChildrenView->value);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'week' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            ...$this->queryKeyChecks(),
            function (Validator $validator): void {
                $week = $this->query('week');

                if ($validator->errors()->has('week') || ! is_string($week) || $week === '') {
                    return;
                }

                $starts = array_column(GuardianWeeklyQuery::weeks(LearnerClock::today()), 'start');

                if (! in_array($week, $starts, true)) {
                    $validator->errors()->add('week', (string) __('analytics.validation.week_unavailable'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['week' => (string) __('analytics.fields.week')];
    }

    /**
     * @return list<string>
     */
    protected function allowedQueryKeys(): array
    {
        return ['week'];
    }

    public function week(): ?string
    {
        $week = $this->query('week');

        return is_string($week) && $week !== '' ? $week : null;
    }

    public function child(): CurrentGuardianChild
    {
        return app(CurrentGuardianChild::class);
    }
}
