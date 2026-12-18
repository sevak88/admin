<?php

namespace WebtopUs\Admin\Widgets;

use BackedEnum;
use Closure;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Widgets\Concerns\FormatsNumbers;
use WebtopUs\Admin\Widgets\Concerns\HasRanges;

/**
 * A small table of any rows the host returns, such as top products or figures from another system.
 *
 * Only declared columns are sent, and only scalar values. The rows callback reads whatever the host
 * chooses, so limit who sees the table with canSee() when the rows are not for every admin.
 */
class Table extends Widget
{
    use FormatsNumbers;
    use HasRanges;

    /** The most rows a table widget sends. */
    public const MAX_ROWS = 100;

    protected string $width = '1/2';

    /** @var array<string, string> */
    private array $columns = [];

    /** @var array<int, string> */
    private array $numericColumns = [];

    /** @var (Closure(Period, DateRange): iterable<mixed>)|null */
    private ?Closure $rowsCallback = null;

    /**
     * Declare the columns, as key => heading, in order.
     *
     * @param  array<string, string>  $columns
     *
     * @throws InvalidArgumentException For an empty list.
     */
    public function columns(array $columns): static
    {
        if ($columns === []) {
            throw new InvalidArgumentException('A table needs at least one column.');
        }

        $this->columns = $columns;

        return $this;
    }

    /**
     * Align these columns right and format them with the widget's number format, such as currency().
     */
    public function numeric(string ...$columns): static
    {
        $this->numericColumns = array_values(array_unique($columns));

        return $this;
    }

    /**
     * Return the rows, each an array or object keyed by column. Called with the period and the range.
     *
     * @param  Closure(Period, DateRange): iterable<mixed>  $rowsCallback
     */
    public function rows(Closure $rowsCallback): static
    {
        $this->rowsCallback = $rowsCallback;

        return $this;
    }

    public function component(): string
    {
        return 'table';
    }

    public function dataRules(): array
    {
        return $this->rangeRules();
    }

    /**
     * @return array{rows: array<int, array<string, string|int|float|bool|null>>, range: string}
     *
     * @throws LogicException Without columns() or rows(), or with a numeric column that is not declared.
     */
    public function data(array $parameters): array
    {
        if ($this->columns === [] || $this->rowsCallback === null) {
            throw new LogicException("The [{$this->key}] table needs columns() and rows().");
        }

        $range = $this->chosenRange($parameters);
        $rows = [];

        foreach (($this->rowsCallback)($range->period(), $range) as $row) {
            if (count($rows) === self::MAX_ROWS) {
                break;
            }

            $values = match (true) {
                $row instanceof Arrayable => $row->toArray(),
                is_object($row) => get_object_vars($row),
                default => (array) $row,
            };

            $rows[] = array_map(
                fn (string $key): string|int|float|bool|null => $this->cell($values[$key] ?? null),
                array_combine(array_keys($this->columns), array_keys($this->columns)),
            );
        }

        return ['rows' => $rows, 'range' => $range->value];
    }

    /**
     * @throws LogicException With a numeric column that is not declared.
     */
    public function meta(): array
    {
        foreach ($this->numericColumns as $column) {
            if (! array_key_exists($column, $this->columns)) {
                throw new LogicException("The [{$this->key}] table formats [{$column}] as a number, but has no such column.");
            }
        }

        return [
            ...$this->rangeMeta(),
            ...$this->numberMeta(),
            'columns' => array_map(fn (string $key, string $label): array => [
                'key' => $key,
                'label' => $label,
                'numeric' => in_array($key, $this->numericColumns, true),
            ], array_keys($this->columns), $this->columns),
        ];
    }

    /**
     * A cell is a scalar or null. Enums send their value, and anything else is dropped.
     */
    private function cell(mixed $value): string|int|float|bool|null
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        return is_scalar($value) ? $value : null;
    }
}
