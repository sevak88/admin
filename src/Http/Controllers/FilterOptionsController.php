<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\Filters\BelongsToFilter;
use WebtopUs\Admin\Filters\Filter;
use WebtopUs\Admin\Resource;

class FilterOptionsController
{
    private const PER_PAGE = 25;

    /**
     * Search the records a relationship filter can choose from, one page at a time, as the field options route does.
     */
    public function __invoke(Request $request, Resource $adminResource, string $filter): JsonResponse
    {
        $belongsToFilter = collect($adminResource->filtersFor($request->user()))
            ->first(fn (Filter $candidate): bool => $candidate->key === $filter);

        abort_unless($belongsToFilter instanceof BelongsToFilter, 404);

        $related = $belongsToFilter->relatedResource();

        $adminResource->authorizeAbility('viewAny');
        $related->authorizeAbility('viewAny');

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = $related->query();

        if (filled($validated['search'] ?? null)) {
            $related->applySearch($query, $validated['search']);
        }

        $records = $related->applySort($query, null, 'desc')->simplePaginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map(
                fn (Model $record): array => ['id' => $record->getKey(), 'title' => $related->title($record)],
                $records->items(),
            ),
            'meta' => ['has_more' => $records->hasMorePages()],
        ]);
    }
}
