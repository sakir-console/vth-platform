<?php

namespace App\Modules\Curriculum\Http\Requests;

use App\Modules\Curriculum\Enums\SectionTerm;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Support\Text\CleansPlainTextInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * A new draft of a curriculum: the textbook edition and title, and the
 * section term (default: the current version's term, else "chapter").
 */
final class StoreCurriculumVersionRequest extends FormRequest
{
    use CleansPlainTextInput;

    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformCurriculumAuthor->value);
    }

    /**
     * @return list<string>
     */
    protected function plainTextFields(): array
    {
        return ['textbook_edition', 'textbook_title.bn', 'textbook_title.en'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...array_fill_keys(SaveCurriculumDocumentRequest::PROHIBITED, ['prohibited']),
            'textbook_edition' => ['required', 'string', 'between:1,40'],
            'textbook_title' => ['required', 'array:bn,en'],
            'textbook_title.bn' => ['required', 'string', 'between:1,150'],
            'textbook_title.en' => ['nullable', 'string', 'between:1,150'],
            'section_term' => ['nullable', 'string', Rule::enum(SectionTerm::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'textbook_edition' => __('curriculum.fields.textbook_edition'),
            'textbook_title' => __('curriculum.fields.textbook_title'),
            'textbook_title.bn' => __('curriculum.fields.textbook_title'),
            'textbook_title.en' => __('curriculum.fields.textbook_title'),
            'section_term' => __('curriculum.fields.section_term'),
        ];
    }

    public function edition(): string
    {
        return (string) $this->validated('textbook_edition');
    }

    /**
     * @return array{bn: string, en: string|null}
     */
    public function title(): array
    {
        $english = $this->validated('textbook_title.en');

        return ['bn' => (string) $this->validated('textbook_title.bn'), 'en' => $english === null ? null : (string) $english];
    }

    public function term(): ?SectionTerm
    {
        $term = $this->validated('section_term');

        return $term === null ? null : SectionTerm::from((string) $term);
    }
}
