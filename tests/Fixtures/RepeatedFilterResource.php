<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Filters\BooleanFilter;

/**
 * Declares two filters with the same key, which admin:doctor reports.
 */
class RepeatedFilterResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'repeated-filter-posts';
    }

    public function filters(): array
    {
        return [
            BooleanFilter::make('Archived', 'is_archived'),
            BooleanFilter::make('Archived', 'is_archived'),
        ];
    }
}
