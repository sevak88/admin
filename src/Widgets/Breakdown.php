<?php

namespace WebtopUs\Admin\Widgets;

use BackedEnum;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Widgets\Concerns\AggregatesResource;
use WebtopUs\Admin\Widgets\Concerns\FormatsNumbers;
use WebtopUs\Admin\Widgets\Concerns\HasRanges;

/**
 * A donut or bar chart of one number split by a column's values, such as orders by status.
 *
 * Groups are computed by the database, largest first. With limit(), the smaller groups are added
 * together as Other.
 */
class Breakdown extends Widget
{
    use AggregatesResource;
    use FormatsNumbers;
    use HasRanges;

    /** The key of the group that holds everything past limit(). */
    public const OTHER_KEY = '__other';

    /** The most groups a breakdown shows without limit(), so a column with many values stays readable. */
    public const MAX_GROUPS = 50;

    protected string $width = '1/3';

    private ?string $groupColumn = null;

    /** @var array<int|string, string>|Closure(array<int, int|string>): array<int|string, string> */
    private array|Closure $labels = [];

    /** @var array<int|string, string> */
    private array $colors = [];

    private ?int $limit = null;

    private string $chart = 'donut';

    /**
     * Split the aggregate by this column's values. Rows with no value form one group.
     */
    public function groupBy(string $column): static
    {
        $this->groupColumn = $column;

        return $this;
    }

    /**
     * Compute the groups with a callback, which returns totals keyed by group.
     *
     * @param  Closure(Period, DateRange): array<int|string, int|float|string|null>  $valueCallback
     */
    public function value(Closure $valueCallback): static
    {
        $this->valueCallback = $valueCallback;
        $this->resourceClass = null;
        $this->aggregate = null;

        return $this;
    }

    /**
     * Name the groups, as value => label, or with a callback receiving the keys shown, such as category IDs.
     *
     * Groups without a label show their value.
     *
     * @param  array<int|string, string>|Closure(array<int, int|string>): array<int|string, string>  $labels
     */
    public function labels(array|Closure $labels): static
    {
        $this->labels = $labels;

        return $this;
    }

    /**
     * Name the groups from a backed enum's cases, with label() when the enum has one, as Select::enum() does.
     *
     * @param  class-string  $enumClass
     *
     * @throws InvalidArgumentException When the class is not a backed enum.
     */
    public function enum(string $enumClass): static
    {
        if (! is_subclass_of($enumClass, BackedEnum::class)) {
            throw new InvalidArgumentException("[{$enumClass}] is not a backed enum, so it cannot name breakdown groups.");
        }

        $labels = [];

        foreach ($enumClass::cases() as $case) {
            $labels[$case->value] = method_exists($case, 'label') ? (string) $case->label() : Str::headline($case->name);
        }

        $this->labels = $labels;

        return $this;
    }

    /**
     * Colour groups, as value => colour from Select::BADGE_COLORS. Other groups take colours in turn.
     *
     * @param  array<int|string, string>  $colors
     *
     * @throws InvalidArgumentException For a colour outside the palette.
     */
    public function colors(array $colors): static
    {
        $this->colors = array_map(self::checkedColor(...), $colors);

        return $this;
    }

    /**
     * Show the largest groups, and add the rest together as Other.
     *
     * @throws InvalidArgumentException For fewer than 1 or more than MAX_GROUPS groups.
     */
    public function limit(int $limit): static
    {
        if ($limit < 1 || $limit > self::MAX_GROUPS) {
            throw new InvalidArgumentException('A breakdown shows from 1 to '.self::MAX_GROUPS.' groups.');
        }

        $this->limit = $limit;

        return $this;
    }

    public function donut(): static
    {
        $this->chart = 'donut';

        return $this;
    }

    /**
     * Horizontal bars, which suit long labels and many groups better than a donut.
     */
    public function bars(): static
    {
        $this->chart = 'bar';

        return $this;
    }

    public function component(): string
    {
        return 'breakdown';
    }

    public function isVisibleTo(Authenticatable $user): bool
    {
        return parent::isVisibleTo($user) && $this->canReadResource($user);
    }

    public function dataRules(): array
    {
        return $this->rangeRules();
    }

    /**
     * @return array{segments: array<int, array{key: int|string|null, label: string, value: int|float|null, color: ?string}>, total: int|float|null, range: string}
     *
     * @throws LogicException When the breakdown has no source, or an aggregate without groupBy().
     */
    public function data(array $parameters): array
    {
        $range = $this->chosenRange($parameters);
        $groups = $this->groups($range->period(), $range);

        // Largest first. Ties put the group without a value last, then follow the keys, so the order never depends on the database.
        uksort($groups, fn (int|string $first, int|string $second): int => [$groups[$second] ?? 0, $first === '' ? 1 : 0, (string) $first]
            <=> [$groups[$first] ?? 0, $second === '' ? 1 : 0, (string) $second]);

        $limit = $this->limit ?? self::MAX_GROUPS;
        $shown = array_slice($groups, 0, $limit, true);
        $rest = array_slice($groups, $limit, null, true);
        $labels = $this->labelsFor(array_values(array_filter(array_keys($shown), fn (int|string $key): bool => $key !== '')));

        $segments = [];

        foreach ($shown as $key => $value) {
            $isEmpty = $key === '';

            $segments[] = [
                'key' => $isEmpty ? null : $key,
                'label' => $isEmpty ? (string) __('admin::ui.breakdown_none') : ($labels[$key] ?? (string) $key),
                'value' => $value,
                'color' => $isEmpty ? 'gray' : ($this->colors[$key] ?? null),
            ];
        }

        if ($rest !== [] && $this->isAdditive()) {
            $segments[] = [
                'key' => self::OTHER_KEY,
                'label' => (string) __('admin::ui.breakdown_other'),
                'value' => array_sum(array_map(fn (int|float|null $value): int|float => $value ?? 0, $rest)),
                'color' => 'gray',
            ];
        }

        return [
            'segments' => $segments,
            'total' => $this->isAdditive() ? array_sum(array_map(fn (int|float|null $value): int|float => $value ?? 0, $groups)) : null,
            'range' => $range->value,
        ];
    }

    public function meta(): array
    {
        return [
            ...$this->rangeMeta(),
            'chart' => $this->chart,
            'shows_total' => $this->isAdditive(),
            ...$this->numberMeta(),
        ];
    }

    /**
     * Totals keyed by group, with '' for rows that have no value.
     *
     * @return array<int|string, int|float|null>
     *
     * @throws LogicException When the breakdown has no source, or an aggregate without groupBy().
     */
    private function groups(Period $period, DateRange $range): array
    {
        if ($this->valueCallback !== null) {
            $groups = [];

            foreach (($this->valueCallback)($period, $range) as $key => $value) {
                $groups[$key] = $this->toNumber($value);
            }

            return $groups;
        }

        if ($this->groupColumn === null) {
            throw new LogicException("The [{$this->key}] breakdown needs groupBy() to split its aggregate.");
        }

        $query = $this->periodQuery($period);
        $column = $this->qualify($this->groupColumn);

        $groups = [];

        $rows = $query
            ->select(["{$column} as group_key", $this->aggregateSelect()])
            ->groupBy($column)
            ->get();

        foreach ($rows as $row) {
            /** @var object{group_key: int|string|null, aggregate: int|float|string|null} $row */
            $groups[$row->group_key ?? ''] = $this->toNumber($row->aggregate);
        }

        return $groups;
    }

    /**
     * @param  array<int, int|string>  $keys
     * @return array<int|string, string>
     */
    private function labelsFor(array $keys): array
    {
        return $this->labels instanceof Closure ? ($this->labels)($keys) : $this->labels;
    }
}
