<?php

namespace WebtopUs\Admin\Widgets;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Widgets\Concerns\AggregatesResource;
use WebtopUs\Admin\Widgets\Concerns\FormatsNumbers;
use WebtopUs\Admin\Widgets\Concerns\HasRanges;
use WebtopUs\Admin\Widgets\Sql\DateBucket;

/**
 * A chart of one number over time, such as orders per day, drawn with Chart.js.
 *
 * Points are grouped by the database, so only the totals per step leave it. Steps with no
 * records are filled in, with 0 for counts and sums and null for averages and extremes.
 */
class Trend extends Widget
{
    use AggregatesResource;
    use FormatsNumbers;
    use HasRanges;

    /** The most points a chart shows. A range with more moves to the next larger unit, and all time keeps the latest. */
    public const MAX_POINTS = 400;

    protected string $width = '1/2';

    private string $chart = 'line';

    private ?TrendUnit $unit = null;

    private ?string $color = null;

    private bool $showsTotal = true;

    private bool $isLowerBetter = false;

    /**
     * Compute the points with a callback, which returns totals keyed by the start of each step.
     *
     * Keys use TrendUnit::key(), such as 2026-11-07, and missing steps are filled with 0.
     *
     * @param  Closure(Period, TrendUnit, DateRange): array<string, int|float|string|null>  $valueCallback
     */
    public function value(Closure $valueCallback): static
    {
        $this->valueCallback = $valueCallback;
        $this->resourceClass = null;
        $this->aggregate = null;

        return $this;
    }

    /**
     * Group points by this unit for every range, instead of the unit each range picks.
     */
    public function unit(TrendUnit $unit): static
    {
        $this->unit = $unit;

        return $this;
    }

    public function line(): static
    {
        $this->chart = 'line';

        return $this;
    }

    /**
     * A line with the area under it filled.
     */
    public function area(): static
    {
        $this->chart = 'area';

        return $this;
    }

    public function bars(): static
    {
        $this->chart = 'bar';

        return $this;
    }

    /**
     * Colour the line or bars, with a colour from Select::BADGE_COLORS. Defaults to the accent colour.
     *
     * @throws InvalidArgumentException For any other colour.
     */
    public function color(string $color): static
    {
        $this->color = self::checkedColor($color);

        return $this;
    }

    /**
     * Leave out the total above the chart, and its change on the previous period.
     */
    public function withoutTotal(): static
    {
        $this->showsTotal = false;

        return $this;
    }

    /**
     * Show a fall in the total as good news, for numbers such as refunds or errors.
     */
    public function lowerIsBetter(bool $isLowerBetter = true): static
    {
        $this->isLowerBetter = $isLowerBetter;

        return $this;
    }

    public function component(): string
    {
        return 'trend';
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
     * @return array{labels: array<int, string>, values: array<int, int|float|null>, unit: string, total: int|float|null, previous_total: int|float|null, change: float|null, range: string}
     *
     * @throws LogicException When the trend has no source, or groups dates on an unsupported database.
     */
    public function data(array $parameters): array
    {
        $range = $this->chosenRange($parameters);
        $period = $range->period();
        $unit = $this->unitFor($period, $range);
        $totals = $this->totals($period, $unit, $range);
        $labels = $this->steps($period, $unit, $totals);

        $values = array_map(
            fn (string $label): int|float|null => $totals[$label] ?? ($this->isAdditive() ? 0 : null),
            $labels,
        );

        $hasTotal = $this->showsTotal && $this->isAdditive();
        $total = $hasTotal ? array_sum(array_filter($values, fn (int|float|null $value): bool => $value !== null)) : null;
        $previousPeriod = $hasTotal ? $range->previousPeriod() : null;
        $previousTotal = $previousPeriod === null ? null : array_sum(array_filter($this->totals($previousPeriod, $unit, $range), fn (int|float|null $value): bool => $value !== null));

        return [
            'labels' => $labels,
            'values' => $values,
            'unit' => $unit->value,
            'total' => $total,
            'previous_total' => $previousTotal,
            'change' => Change::between($total, $previousTotal),
            'range' => $range->value,
        ];
    }

    public function meta(): array
    {
        return [
            ...$this->rangeMeta(),
            'chart' => $this->chart,
            'color' => $this->color,
            'shows_total' => $this->showsTotal && $this->isAdditive(),
            'lower_is_better' => $this->isLowerBetter,
            ...$this->numberMeta(),
        ];
    }

    /**
     * The unit for this range, moved up while the period would need more than MAX_POINTS points.
     */
    private function unitFor(Period $period, DateRange $range): TrendUnit
    {
        $unit = $this->unit ?? TrendUnit::forRange($range);

        if ($period->start === null) {
            return $unit;
        }

        while (($larger = $unit->larger()) !== null && $this->stepCount($period->start, $period->end, $unit) > self::MAX_POINTS) {
            $unit = $larger;
        }

        return $unit;
    }

    /**
     * The totals per step that have records, keyed by step.
     *
     * @return array<string, int|float|null>
     *
     * @throws LogicException When the trend has no source, or groups dates on an unsupported database.
     */
    private function totals(Period $period, TrendUnit $unit, DateRange $range): array
    {
        if ($this->valueCallback !== null) {
            $totals = [];

            foreach (($this->valueCallback)($period, $unit, $range) as $key => $value) {
                $totals[(string) $key] = $this->toNumber($value);
            }

            return $totals;
        }

        $query = $this->periodQuery($period);
        $connection = $query->getConnection();
        $driver = $connection instanceof Connection ? $connection->getDriverName() : '';
        $column = $this->qualify($this->dateColumn);

        /** @var array<string, int|float|string|null> $rows */
        $rows = $query
            ->select([new DateBucket($unit, $driver, $column, 'bucket'), $this->aggregateSelect()])
            ->groupBy(new DateBucket($unit, $driver, $column))
            ->pluck('aggregate', 'bucket')
            ->all();

        return array_map($this->toNumber(...), $rows);
    }

    /**
     * Every step from the period's start, or from the first step with a total for all time, to the end.
     *
     * All time can span more steps than MAX_POINTS when a unit is forced, so it keeps the latest ones.
     *
     * @param  array<string, int|float|null>  $totals
     * @return array<int, string>
     */
    private function steps(Period $period, TrendUnit $unit, array $totals): array
    {
        $start = $period->start;

        if ($start === null) {
            if ($totals === []) {
                return [];
            }

            $start = CarbonImmutable::parse(min(array_keys($totals)));
        }

        $steps = [];
        $step = $unit->startOf($start);

        while ($step <= $period->end) {
            $steps[] = $unit->key($step);
            $step = $unit->next($step);
        }

        return array_slice($steps, -self::MAX_POINTS);
    }

    private function stepCount(CarbonImmutable $start, CarbonImmutable $end, TrendUnit $unit): int
    {
        $count = 0;
        $step = $unit->startOf($start);

        while ($step <= $end && $count <= self::MAX_POINTS) {
            $count++;
            $step = $unit->next($step);
        }

        return $count;
    }
}
