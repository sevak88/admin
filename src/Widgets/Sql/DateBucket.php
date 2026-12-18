<?php

namespace WebtopUs\Admin\Widgets\Sql;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use LogicException;
use WebtopUs\Admin\Widgets\TrendUnit;

/**
 * A date column turned into the key of its trend step, such as 2026-11-07, optionally with an alias.
 *
 * The grammar quotes the column when the query compiles, so a column name can never add SQL.
 */
final readonly class DateBucket implements Expression
{
    public function __construct(private TrendUnit $unit, private string $driver, private string $column, private ?string $alias = null) {}

    /**
     * @throws LogicException For a database driver outside TrendUnit::DRIVERS.
     */
    public function getValue(Grammar $grammar): string
    {
        $sql = $this->unit->sql($this->driver, $grammar->wrap($this->column));

        return $this->alias === null ? $sql : "{$sql} as ".$grammar->wrap($this->alias);
    }
}
