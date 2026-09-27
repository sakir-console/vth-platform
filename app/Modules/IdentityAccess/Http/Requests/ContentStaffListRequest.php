<?php

namespace App\Modules\IdentityAccess\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Http\Requests\ListRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The content-staff list: `status` = active (default: at least one active
 * content role) | revoked (none active) | all; `q` searches display names.
 */
final class ContentStaffListRequest extends ListRequest
{
    public const STATUSES = ['active', 'revoked', 'all'];

    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformContentStaffView->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', 'string', Rule::in(self::STATUSES)],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => __('content_staff.fields.status'),
            'q' => __('content_staff.fields.q'),
        ];
    }

    public function status(): string
    {
        return (string) ($this->validated('status') ?? 'active');
    }

    public function search(): ?string
    {
        $term = trim((string) $this->validated('q'));

        return $term === '' ? null : $this->likeTerm($term);
    }
}
