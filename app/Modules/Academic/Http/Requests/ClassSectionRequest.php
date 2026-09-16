<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Http\Requests\ProhibitedInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Adds (POST) or renames (PATCH, pinned to the version) a section. Names are
 * unique within the class and compared case-insensitively.
 */
final class ClassSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteAcademicStructureManage);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ProhibitedInput::rules('status', 'session_class_id'),
            'name' => ['required', 'string', 'min:1', 'max:32'],
            'version' => $this->isMethod('PATCH') ? ['required', 'integer', 'min:1'] : ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => __('academics.fields.section_name'), 'version' => __('academics.fields.version')];
    }

    public function sectionName(): string
    {
        return (string) $this->validated('name');
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}
