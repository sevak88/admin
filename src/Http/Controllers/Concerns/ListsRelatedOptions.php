<?php

namespace WebtopUs\Admin\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use WebtopUs\Admin\Resource;

/**
 * Answers one page of the records a relationship field can choose from.
 */
trait ListsRelatedOptions
{
    /**
     * The validation rules of a page request.
     *
     * @return array<string, list<string>>
     */
    protected function optionPageRules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Search the query with the related resource's searchable fields, newest first, 25 at a time.
     *
     * Pages have no total, so scrolling never runs a count on a large table.
     *
     * @param  Builder<Model>  $query
     */
    protected function optionPage(Resource $related, Builder $query, ?string $search): JsonResponse
    {
        if (filled($search)) {
            $related->applySearch($query, $search);
        }

        $records = $related->applySort($query, null, 'desc')->simplePaginate(25);

        return new JsonResponse([
            'data' => array_map(
                fn (Model $record): array => ['id' => $record->getKey(), 'title' => $related->title($record)],
                $records->items(),
            ),
            'meta' => ['has_more' => $records->hasMorePages()],
        ]);
    }
}
