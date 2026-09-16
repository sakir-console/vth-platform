<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Http\Requests\ProhibitedInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreSessionClassRequest extends FormRequest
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
            ...ProhibitedInput::rules('status', 'academic_session_id'),
            'academic_level_id' => ['required', 'string', 'ulid', Rule::exists('academic_levels', 'id')->where('status', 'active')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['academic_level_id' => __('academics.fields.academic_level_id')];
    }

    public function levelId(): string
    {
        return strtolower((string) $this->validated('academic_level_id'));
    }
}
