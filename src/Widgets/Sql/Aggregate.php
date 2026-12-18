<?php

namespace WebtopUs\Admin\Widgets\Sql;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use InvalidArgumentException;

/**
 * An aggregate such as SUM("orders"."total") as aggregate, for queries grouped by another column.
 *
 * The grammar quotes the column when the query compiles, so a column name can never add SQL.
 */
final readonly class Aggregate implements Expression
{
    /** Aggregate functions a widget can use. */
    public const FUNCTIONS = ['count', 'sum', 'avg', 'min', 'max'];

    /**
     * @throws InvalidArgumentException For a function outside FUNCTIONS.
     */
    public function __construct(private string $function, private string $column, private string $alias = 'aggregate')
    {
        if (! in_array($function, self::FUNCTIONS, true)) {
            throw new InvalidArgumentException("[{$function}] is not an aggregate a widget can use.");
        }
    }

    public function getValue(Grammar $grammar): string
    {
        $column = $this->column === '*' ? '*' : $grammar->wrap($this->column);

        return strtoupper($this->function)."({$column}) as ".$grammar->wrap($this->alias);
    }
}
