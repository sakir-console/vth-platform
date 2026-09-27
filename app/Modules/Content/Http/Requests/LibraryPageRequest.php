<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\Content\Support\LibraryScope;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Support\Localization\BengaliDigits;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The curriculum of one class subject in the institute library (routes 33
 * and 36), optionally narrowed to a textbook page (1–999; Bengali digits
 * are accepted). Authorization runs first, as on every library route: the
 * academics permission, then the content permission of the route's area.
 */
final class LibraryPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $context = app(CurrentInstitute::class);

        if ($this->route('instructorAssignment') === null) {
            LibraryScope::authorizeLibrary($context);
        } else {
            LibraryScope::authorizeAssigned($context);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $page = $this->query('textbook_page');

        if (is_string($page)) {
            $this->merge(['textbook_page' => trim(BengaliDigits::toLatin($page))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['textbook_page' => ['sometimes', 'nullable', 'integer', 'between:1,999']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['textbook_page' => __('content.fields.textbook_page')];
    }

    public function textbookPage(): ?int
    {
        $page = $this->validated('textbook_page');

        return $page === null || $page === '' ? null : (int) $page;
    }
}
