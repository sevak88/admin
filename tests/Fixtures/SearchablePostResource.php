<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Search\GlobalSearch;

/**
 * Posts in the global search. Set $search to change it, or to null to leave posts out.
 */
class SearchablePostResource extends PostResource
{
    public static ?GlobalSearch $search = null;

    public static bool $usesDefaultSearch = true;

    public static function uriKey(): string
    {
        return 'searchable-posts';
    }

    public function globalSearch(): ?GlobalSearch
    {
        return self::$usesDefaultSearch ? GlobalSearch::make()->subtitle(fn (Post $post): string => "{$post->views} views") : self::$search;
    }

    public static function reset(): void
    {
        self::$search = null;
        self::$usesDefaultSearch = true;
    }
}
