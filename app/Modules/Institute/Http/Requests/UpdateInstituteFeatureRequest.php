<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Enable or disable one institute feature. A reason is required to disable;
 * `version` is the value last read (0 before the feature was ever changed).
 */
final class UpdateInstituteFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformInstituteFeaturesManage->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ProhibitedInput::rules('status', 'feature_key', 'changed_by_user_id'),
            'enabled' => ['required', 'boolean'],
            'version' => ['required', 'integer', 'min:0'],
            'reason' => [Rule::requiredIf(fn (): bool => $this->has('enabled') && ! $this->boolean('enabled')), 'nullable', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'enabled' => __('institutes.features.fields.enabled'),
            'version' => __('institutes.features.fields.version'),
            'reason' => __('institutes.features.fields.reason'),
        ];
    }

    public function enabled(): bool
    {
        return (bool) $this->validated('enabled');
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function reason(): ?string
    {
        $reason = trim((string) $this->validated('reason'));

        return $reason === '' ? null : $reason;
    }
}
