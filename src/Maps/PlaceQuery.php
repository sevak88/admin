<?php

namespace WebtopUs\Admin\Maps;

/**
 * What a place search is limited to, beyond the text typed.
 */
final readonly class PlaceQuery
{
    /**
     * @param  list<string>  $countries  ISO 3166-1 alpha-2 codes in lower case, or empty for anywhere.
     * @param  string|null  $session  A token joining one search and the choice it ends with, which Google bills as one session.
     */
    public function __construct(
        public array $countries = [],
        public string $language = 'en',
        public ?string $session = null,
        public int $limit = 5,
    ) {}
}
