<?php

namespace WebtopUs\Admin\Filters;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * The base of every list filter, core or third-party, in the same way Field is for fields.
 *
 * The request can only name a filter by its key and send a value, which is
 * validated by rules() before apply() sees it. Columns come from PHP code,
 * never from the request.
 *
 * @phpstan-consistent-constructor
 */
abstract class Filter
{
    public const KEY_PATTERN = '/^[a-z0-9]+(?:_[a-z0-9]+)*$/';

    public readonly string $key;

    protected string $column;

    protected mixed $defaultValue = null;

    /** @var (Closure(Builder<Model>, mixed): (Builder<Model>|null))|null */
    protected ?Closure $queryCallback = null;

    /** @var (Closure(Authenticatable): bool)|null */
    protected ?Closure $visibilityCallback = null;

    /**
     * @throws InvalidArgumentException When the key is not lowercase letters, digits and single underscores.
     */
    public function __construct(public readonly string $label, ?string $column = null)
    {
        $this->column = $column ?? Str::snake($label);
        $this->key = $this->column;

        if (preg_match(self::KEY_PATTERN, $this->key) !== 1) {
            throw new InvalidArgumentException("[{$this->key}] is not a valid filter key. Pass a column such as `created_at` as the second argument.");
        }
    }

    /**
     * Create a filter. The column defaults to the label in snake case, and names the filter in URLs.
     */
    public static function make(string $label, ?string $column = null): static
    {
        return new static($label, $column);
    }

    /**
     * Get the name of the frontend component that renders the control.
     */
    abstract public function component(): string;

    /**
     * Get the validation rules for the value, keyed by the path below it.
     *
     * The empty key holds the rules for the value itself, and keys such as
     * `from` or `*` hold rules for its parts.
     *
     * @return array<string, array<int, mixed>>
     */
    abstract public function rules(): array;

    /**
     * Limit the query to records matching a validated, non-empty value.
     *
     * Core filters filter their column. A custom filter overrides this, or a
     * host passes its own query with query().
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     *
     * @throws LogicException When the filter has no query of its own.
     */
    public function apply(Builder $query, mixed $value): Builder
    {
        throw new LogicException(static::class.' needs ->query() or its own apply() method.');
    }

    /**
     * Replace the filter's own query, such as to filter by a relationship or a calculated value.
     *
     * The callback receives the query and the prepared value, and may return the query or nothing.
     *
     * @param  Closure(Builder<Model>, mixed): (Builder<Model>|null)  $callback
     */
    public function query(Closure $callback): static
    {
        $this->queryCallback = $callback;

        return $this;
    }

    /**
     * Set a value applied when the list opens. People can still clear it.
     */
    public function default(mixed $defaultValue): static
    {
        $this->defaultValue = $defaultValue;

        return $this;
    }

    /**
     * Show the filter only to admins the callback accepts.
     *
     * @param  Closure(Authenticatable): bool  $callback
     */
    public function canSee(Closure $callback): static
    {
        $this->visibilityCallback = $callback;

        return $this;
    }

    public function isVisibleTo(?Authenticatable $user): bool
    {
        return $this->visibilityCallback === null || ($user !== null && ($this->visibilityCallback)($user) === true);
    }

    public function defaultValue(): mixed
    {
        return $this->defaultValue;
    }

    public function column(): string
    {
        return $this->column;
    }

    /**
     * Get settings the frontend control needs.
     *
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return [];
    }

    /**
     * Turn a validated value from the query string into the value apply() receives, such as a string into a boolean.
     */
    public function prepare(mixed $value): mixed
    {
        return $value;
    }

    /**
     * Determine whether a value turns the filter on. Empty values, such as a cleared input, leave the list unfiltered.
     */
    public function isActive(mixed $value): bool
    {
        if (is_array($value)) {
            return array_filter($value, fn (mixed $part): bool => $part !== null && $part !== '' && $part !== []) !== [];
        }

        return $value !== null && $value !== '';
    }

    /**
     * Get text describing an active value, shown on the list's filter chip.
     */
    public function valueLabel(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * Filter the query with the host's callback, or the filter's own query.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function filter(Builder $query, mixed $value): Builder
    {
        $prepared = $this->prepare($value);

        if ($this->queryCallback === null) {
            return $this->apply($query, $prepared);
        }

        return ($this->queryCallback)($query, $prepared) ?? $query;
    }

    /**
     * Get the definition sent to the frontend.
     *
     * @return array<string, mixed>
     */
    public function toDefinition(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'component' => $this->component(),
            'default' => $this->defaultValue,
            'meta' => $this->meta(),
        ];
    }

    /**
     * Qualify the column with the query's table, so joins and relationship subqueries cannot make it ambiguous.
     *
     * @param  Builder<Model>  $query
     */
    protected function qualifiedColumn(Builder $query): string
    {
        return $query->qualifyColumn($this->column);
    }
}
