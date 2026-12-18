<?php

namespace WebtopUs\Admin\Search;

use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Puts a resource in the topbar's search, across every resource, and sets what each result shows.
 *
 * Return one from Resource::globalSearch(). It searches the resource's
 * searchable fields through its query(), as the list's search does.
 *
 * @phpstan-consistent-constructor
 */
class GlobalSearch
{
    /**
     * The most results one resource may show.
     */
    public const int MAX_LIMIT = 20;

    protected int $limit = 5;

    /** @var (Closure(Model): (string|null))|null */
    protected ?Closure $subtitleCallback = null;

    public static function make(): static
    {
        return new static;
    }

    /**
     * Set how many results this resource shows. The default is 5.
     *
     * @throws InvalidArgumentException When the number is outside 1 to MAX_LIMIT.
     */
    public function limit(int $limit): static
    {
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new InvalidArgumentException('A global search shows 1 to '.self::MAX_LIMIT.' results per resource.');
        }

        $this->limit = $limit;

        return $this;
    }

    public function resultLimit(): int
    {
        return $this->limit;
    }

    /**
     * Add a second line under each result's title, such as its status. Eager load what it reads in query().
     *
     * @param  Closure(Model): (string|null)  $callback
     */
    public function subtitle(Closure $callback): static
    {
        $this->subtitleCallback = $callback;

        return $this;
    }

    public function subtitleFor(Model $record): ?string
    {
        if ($this->subtitleCallback === null) {
            return null;
        }

        $subtitle = ($this->subtitleCallback)($record);

        return $subtitle === null || $subtitle === '' ? null : $subtitle;
    }
}
