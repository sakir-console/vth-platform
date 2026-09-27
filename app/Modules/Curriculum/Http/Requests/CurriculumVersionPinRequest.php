<?php

namespace App\Modules\Curriculum\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A transition pinned to the version the client last read (`version`).
 */
abstract class CurriculumVersionPinRequest extends FormRequest
{
    abstract protected function permission(): PermissionKey;

    public function authorize(): bool
    {
        return Gate::allows($this->permission()->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...array_fill_keys(SaveCurriculumDocumentRequest::PROHIBITED, ['prohibited']),
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'version' => __('curriculum.fields.version'),
            'message' => __('curriculum.fields.message'),
            'reason' => __('curriculum.fields.reason'),
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}
