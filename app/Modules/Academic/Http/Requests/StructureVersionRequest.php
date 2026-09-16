<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Http\Requests\ProhibitedInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A structure action pinned to the record version: activate a session,
 * archive a class, section or class subject.
 */
class StructureVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteAcademicStructureManage);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ProhibitedInput::rules('status'),
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['version' => __('academics.fields.version'), 'confirm' => __('academics.fields.confirm')];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}
