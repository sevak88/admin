<?php

namespace WebtopUs\Admin\Ordering;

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

    /** How deep a tree may go when maxDepth() sets no limit, so walking up or down a broken tree always ends. */
    public const DEPTH_LIMIT = 32;

    protected ?Closure $userCondition = null;

    protected ?string $parentColumn = null;

    protected ?int $maxDepth = null;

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

    /**
     * Let records hold other records, by the parent's key in a column of the same table.
     *
     * The order then counts within each parent, and the list shows the records as a tree.
     *
     * @throws InvalidArgumentException When the column is not a plain column name, or is the order's own column.
     */
    public function nested(string $column = 'parent_id'): static
    {
        if (preg_match(self::COLUMN_PATTERN, $column) !== 1 || $column === $this->column) {
            throw new InvalidArgumentException("[{$column}] is not a column the admin can nest records by.");
        }

        $this->parentColumn = $column;

        return $this;
    }

    /**
     * Limit the tree to a number of levels, counting the top level as 1.
     *
     * @throws InvalidArgumentException When the number is not between 1 and DEPTH_LIMIT.
     */
    public function maxDepth(int $levels): static
    {
        if ($levels < 1 || $levels > self::DEPTH_LIMIT) {
            throw new InvalidArgumentException('A tree needs between 1 and '.self::DEPTH_LIMIT." levels, not [{$levels}].");
        }

        $this->maxDepth = $levels;

        return $this;
    }

    /**
     * The column holding the parent's key, or null when records are not nested.
     */
    public function parentColumn(): ?string
    {
        return $this->parentColumn;
    }

    public function isNested(): bool
    {
        return $this->parentColumn !== null;
    }

    /**
     * The levels set with maxDepth(), or null when only DEPTH_LIMIT applies.
     */
    public function depthLimit(): ?int
    {
        return $this->maxDepth;
    }

    /**
     * The most levels a tree may have: maxDepth(), or DEPTH_LIMIT.
     */
    public function levels(): int
    {
        return $this->maxDepth ?? self::DEPTH_LIMIT;
    }

    /**
     * Limit a query to the children of a parent, or to the top level for null. Without nesting, it is unchanged.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function siblings(Builder $query, mixed $parentKey): Builder
    {
        if ($this->parentColumn === null) {
            return $query;
        }

        $column = $query->qualifyColumn($this->parentColumn);

        return $parentKey === null ? $query->whereNull($column) : $query->where($column, $parentKey);
    }

    /**
     * The parent's key a record holds, or null at the top level and without nesting.
     */
    public function parentKeyOf(Model $record): mixed
    {
        return $this->parentColumn === null ? null : $record->getAttribute($this->parentColumn);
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
     * Give a new record the next position among its siblings, unless something already set one.
     *
     * @param  Builder<Model>  $query
     */
    public function placeNewRecord(Builder $query, Model $record): void
    {
        if (! $record->exists && $record->getAttribute($this->column) === null) {
            $record->setAttribute($this->column, $this->nextPosition($this->siblings($query, $this->parentKeyOf($record))));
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
