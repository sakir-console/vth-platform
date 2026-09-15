<?php

namespace App\Modules\Institute\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Pagination for list endpoints: page and per_page (at most 50).
 */
class ListRequest extends FormRequest
{
    public const MAX_PER_PAGE = 50;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }

    /**
     * Escapes LIKE wildcards in a search term.
     */
    protected function likeTerm(string $term): string
    {
        return '%'.addcslashes($term, '\\%_').'%';
    }
}
