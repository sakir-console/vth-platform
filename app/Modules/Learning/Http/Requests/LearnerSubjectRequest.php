<?php

namespace App\Modules\Learning\Http\Requests;

use App\Support\Localization\BengaliDigits;

/**
 * One class subject of the student's current class (L2), optionally
 * narrowed to a textbook page (1–999; Bengali digits are accepted).
 */
final class LearnerSubjectRequest extends LearnerReadRequest
{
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
        return ['textbook_page' => __('learning.fields.textbook_page')];
    }

    public function textbookPage(): ?int
    {
        $page = $this->validated('textbook_page');

        return $page === null || $page === '' ? null : (int) $page;
    }
}
