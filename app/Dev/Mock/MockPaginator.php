<?php

namespace App\Dev\Mock;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Paginates an in-memory mock list with Laravel's real paginator, so preview pages
 * receive the same JSON shape a real `->paginate()` query will produce (types/pagination.ts).
 * Preview-only.
 */
final class MockPaginator
{
    /**
     * @param  list<array<string, mixed>>  $items
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public static function paginate(array $items, Request $request, int $perPage = 20): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', '1'));

        return new LengthAwarePaginator(
            items: array_slice($items, ($page - 1) * $perPage, $perPage),
            total: count($items),
            perPage: $perPage,
            currentPage: $page,
            options: [
                'path' => $request->url(),
                'query' => $request->query(),
            ],
        );
    }
}
