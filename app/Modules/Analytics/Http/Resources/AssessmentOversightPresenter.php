<?php

namespace App\Modules\Analytics\Http\Resources;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * A page of AssessmentOversightRows (spec §8.2, O2) with the Paginated<T>
 * meta. Participation is a CountBand; no results, scores or children.
 */
final class AssessmentOversightPresenter
{
    /**
     * @param  LengthAwarePaginator<int, mixed>|null  $paginator  null when the institute has no active session
     * @return array{current_page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}
     */
    public static function meta(?LengthAwarePaginator $paginator, int $page, int $perPage): array
    {
        if ($paginator === null) {
            return ['current_page' => $page, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0, 'from' => null, 'to' => null];
        }

        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }
}
