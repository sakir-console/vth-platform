<?php

namespace App\Modules\Academic\Http\Resources;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * A paginated list in the API's standard shape (data, links, meta) whose
 * rows need page context that JsonResource collections cannot receive.
 */
final class AcademicPage
{
    /**
     * @template TItem
     *
     * @param  LengthAwarePaginator<int, TItem>  $page
     * @param  callable(TItem): array<string, mixed>  $row
     * @param  array<string, mixed>  $extra
     */
    public static function json(LengthAwarePaginator $page, callable $row, array $extra = []): JsonResponse
    {
        return response()->json([
            'data' => array_map($row, $page->items()),
            'links' => [
                'first' => $page->url(1),
                'last' => $page->url($page->lastPage()),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                ...$extra,
            ],
        ]);
    }
}
