<?php

namespace WebtopUs\Admin\Widgets\Concerns;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Widgets\DateRange;
use WebtopUs\Admin\Widgets\Period;
use WebtopUs\Admin\Widgets\Sql\Aggregate;

/**
 * Computes a widget's numbers with an aggregate over a resource, or with the host's own callback.
 *
 * Aggregates always read through the resource's query(), so its scoping applies, and the widget is
 * only visible to users with the resource's viewAny ability, or with the widget's permission().
 */
trait AggregatesResource
{
    /** @var class-string<AdminResource>|null */
    protected ?string $resourceClass = null;

    /** @var 'count'|'sum'|'avg'|'min'|'max'|null */
    protected ?string $aggregate = null;

    protected string $column = '*';

    protected string $dateColumn = 'created_at';

    protected ?Closure $valueCallback = null;

    /**
     * Count the resource's records, or the non-null values of a column.
     *
     * @param  class-string<AdminResource>  $resource
     */
    public function count(string $resource, string $column = '*'): static
    {
        return $this->aggregateOf('count', $resource, $column);
    }

    /**
     * @param  class-string<AdminResource>  $resource
     */
    public function sum(string $resource, string $column): static
    {
        return $this->aggregateOf('sum', $resource, $column);
    }

    /**
     * @param  class-string<AdminResource>  $resource
     */
    public function average(string $resource, string $column): static
    {
        return $this->aggregateOf('avg', $resource, $column);
    }

    /**
     * @param  class-string<AdminResource>  $resource
     */
    public function min(string $resource, string $column): static
    {
        return $this->aggregateOf('min', $resource, $column);
    }

    /**
     * @param  class-string<AdminResource>  $resource
     */
    public function max(string $resource, string $column): static
    {
        return $this->aggregateOf('max', $resource, $column);
    }

    /**
     * Set the column ranges filter an aggregate by. Defaults to created_at.
     */
    public function dateColumn(string $dateColumn): static
    {
        $this->dateColumn = $dateColumn;

        return $this;
    }

    /**
     * Whether the user may read the resource the aggregate runs over. Callback widgets have none.
     */
    protected function canReadResource(Authenticatable $user): bool
    {
        return $this->resourceClass === null || $this->canReadResourceAs($this->resourceClass, $user);
    }

    /**
     * Whether a total adds up, as it does for counts and sums but not for averages or extremes.
     */
    protected function isAdditive(): bool
    {
        return $this->valueCallback !== null || in_array($this->aggregate, ['count', 'sum'], true);
    }

    /**
     * Get the resource's base query, limited to the period, without its ordering.
     *
     * @throws LogicException When the widget has neither an aggregate nor a value callback.
     */
    protected function periodQuery(Period $period): Builder
    {
        $this->ensureSource();

        /** @var class-string<AdminResource> $resourceClass */
        $resourceClass = $this->resourceClass;

        /** @var AdminResource $resource */
        $resource = app($resourceClass);
        $query = $resource->query()->reorder()->toBase();

        return $period->constrain($query, $this->qualify($this->dateColumn));
    }

    /**
     * The widget's one number for a period, from the value callback or the aggregate.
     *
     * The callback receives the period and the range. A sum over no rows is 0, because no
     * records means a total of zero, while other aggregates over no rows are null.
     *
     * @throws LogicException When the widget has neither an aggregate nor a value callback.
     */
    protected function computeValue(Period $period, DateRange $range): int|float|null
    {
        if ($this->valueCallback !== null) {
            return $this->toNumber(($this->valueCallback)($period, $range));
        }

        $result = $this->aggregateValue($period);

        return $result === null && $this->aggregate === 'sum' ? 0 : $this->toNumber($result);
    }

    /**
     * The aggregate over the period's query, run with Laravel's own aggregate methods.
     */
    protected function aggregateValue(Period $period): mixed
    {
        $query = $this->periodQuery($period);
        $column = $this->column === '*' ? '*' : $this->qualify($this->column);

        return match ($this->aggregate) {
            'sum' => $query->sum($column),
            'avg' => $query->avg($column),
            'min' => $query->min($column),
            'max' => $query->max($column),
            default => $query->count($column),
        };
    }

    /**
     * The aggregate as a select expression, for queries grouped by another column.
     */
    protected function aggregateSelect(): Aggregate
    {
        return new Aggregate((string) $this->aggregate, $this->column === '*' ? '*' : $this->qualify($this->column));
    }

    protected function qualify(string $column): string
    {
        /** @var class-string<AdminResource> $resourceClass */
        $resourceClass = $this->resourceClass;

        return $resourceClass::newModel()->qualifyColumn($column);
    }

    /**
     * @throws LogicException When the widget has neither an aggregate nor a value callback.
     */
    protected function ensureSource(): void
    {
        if ($this->valueCallback === null && ($this->resourceClass === null || $this->aggregate === null)) {
            throw new LogicException("The [{$this->key}] widget needs count(), sum(), average(), min(), max() or value().");
        }
    }

    /**
     * Databases return decimal aggregates as strings, so read them as numbers.
     */
    protected function toNumber(mixed $value): int|float|null
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return str_contains($value, '.') || stripos($value, 'e') !== false ? (float) $value : (int) $value;
        }

        return null;
    }

    /**
     * @param  'count'|'sum'|'avg'|'min'|'max'  $aggregate
     * @param  class-string<AdminResource>  $resource
     *
     * @throws InvalidArgumentException When the class is not an admin resource.
     */
    private function aggregateOf(string $aggregate, string $resource, string $column): static
    {
        if (! is_subclass_of($resource, AdminResource::class)) {
            throw new InvalidArgumentException("[{$resource}] is not an admin resource.");
        }

        $this->aggregate = $aggregate;
        $this->resourceClass = $resource;
        $this->column = $column;
        $this->valueCallback = null;

        return $this;
    }
}
