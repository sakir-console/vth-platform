<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The Studio preview of a lesson version in one language (`locale`, else
 * the request locale).
 */
final class ContentPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformContentView->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['locale' => ['sometimes', 'nullable', 'string', 'in:bn,en']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['locale' => __('content.fields.locale')];
    }

    public function requestedLocale(): string
    {
        $locale = $this->validated('locale');

        return is_string($locale) ? $locale : app()->getLocale();
    }
}
