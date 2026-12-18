<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Search\GlobalSearch;

/**
 * Categories in the global search. Hidden categories are outside its query.
 */
class SearchableCategoryResource extends CategoryResource
{
    public static function uriKey(): string
    {
        return 'searchable-categories';
    }

    public function globalSearch(): ?GlobalSearch
    {
        return GlobalSearch::make();
    }
}
