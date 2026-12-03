<?php

namespace Sevak88\Admin\Ordering;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A resource whose records are put in order by hand, by dragging them on the list.
 *
 * The order is a number in one column of the model's table. Lists, relationship
 * options and global search show records in that order unless sorted otherwise.
 */
class Reorder
{
    /** A plain column name, because it becomes a query identifier. */
    public const COLUMN_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/';

    protected ?Closure $userCondition = null;

    /**
     * @throws InvalidArgumentException When the column is not a plain column name.
     */
    final public function __construct(public readonly string $column)
    {
        if (preg_match(self::COLUMN_PATTERN, $column) !== 1) {
            throw new InvalidArgumentException("[{$column}] is not a column name the admin can order records by.");
        }
    }

    /**
     * Order records by a whole number column, `position` unless named.
     */
    public static function make(string $column = 'position'): static
    {
        return new static($column);
    }

    /**
     * Let only the admins the callback accepts drag records. Everyone else still sees them in order.
     *
     * @param  Closure(Authenticatable): bool  $callback
     */
    public function canRun(Closure $callback): static
    {
        $this->userCondition = $callback;

        return $this;
    }

    public function isAvailableTo(?Authenticatable $user): bool
    {
        return $this->userCondition === null || ($user !== null && ($this->userCondition)($user) === true);
    }

    /**
     * Order a query by the column, with unnumbered records last, then by primary key.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function apply(Builder $query): Builder
    {
        $model = $query->getModel();

        // 1 for a record with no position, so they sort last on every database, which disagree about nulls.
        $isUnnumbered = $model->newQueryWithoutScopes()->toBase()
            ->from($model->getTable(), 'reorder_unnumbered')
            ->selectRaw('count(*)')
            ->whereColumn('reorder_unnumbered.'.$model->getKeyName(), $model->getQualifiedKeyName())
            ->whereNull('reorder_unnumbered.'.$this->column);

        return $query
            ->orderBy($isUnnumbered)
            ->orderBy($query->qualifyColumn($this->column))
            ->orderBy($model->getQualifiedKeyName());
    }

    /**
     * The position a new record takes: after every record of the query.
     *
     * @param  Builder<Model>  $query
     */
    public function nextPosition(Builder $query): int
    {
        $highest = $query->max($query->qualifyColumn($this->column));

        return is_numeric($highest) ? (int) $highest + 1 : 1;
    }

    /**
     * Give a new record the next position, unless something already set one.
     *
     * @param  Builder<Model>  $query
     */
    public function placeNewRecord(Builder $query, Model $record): void
    {
        if (! $record->exists && $record->getAttribute($this->column) === null) {
            $record->setAttribute($this->column, $this->nextPosition($query));
        }
    }

    /**
     * Number every record of the query from 1, in the order it has now, without changing that order.
     *
     * Only needed while records have no position, or share one, because
     * reordering hands the moved records' own positions back out.
     *
     * @param  Builder<Model>  $query
     */
    public function renumber(Builder $query): void
    {
        $model = $query->getModel();
        $keys = $this->apply($query)->pluck($model->getQualifiedKeyName())->all();

        foreach ($keys as $index => $key) {
            $model->newQueryWithoutScopes()->toBase()->where($model->getKeyName(), $key)->update([$this->column => $index + 1]);
        }
    }
}
