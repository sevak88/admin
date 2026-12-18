<?php

namespace WebtopUs\Admin\Widgets;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * A span of time a widget value is computed for. A null start means from the beginning.
 *
 * A current period ends now and includes that moment. A previous period ends where the
 * current one starts, so its end is left out and a record at the boundary counts once.
 */
final readonly class Period
{
    public function __construct(public ?CarbonImmutable $start, public CarbonImmutable $end, public bool $includesEnd = false) {}

    /**
     * Limit a query to this period. Records dated after it, such as in the future, are left out.
     *
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public function constrain(Builder $query, string $column): Builder
    {
        if ($this->start !== null) {
            $query->where($column, '>=', $this->start);
        }

        $query->where($column, $this->includesEnd ? '<=' : '<', $this->end);

        return $query;
    }
}
