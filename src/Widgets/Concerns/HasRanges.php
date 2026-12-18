<?php

namespace WebtopUs\Admin\Widgets\Concerns;

use Illuminate\Validation\Rule;
use InvalidArgumentException;
use WebtopUs\Admin\Widgets\DateRange;

/**
 * Lets the viewer choose the period a widget shows, from the ranges the host offers.
 */
trait HasRanges
{
    /** @var array<int, DateRange> */
    protected array $ranges = [];

    protected ?DateRange $defaultRange = null;

    /**
     * Let the viewer choose between these ranges. The first is the default unless defaultRange() names another.
     *
     * @throws InvalidArgumentException When no range is given.
     */
    public function ranges(DateRange ...$ranges): static
    {
        if ($ranges === []) {
            throw new InvalidArgumentException('A widget needs at least one range.');
        }

        $this->ranges = array_values(array_unique($ranges, SORT_REGULAR));

        return $this;
    }

    public function defaultRange(DateRange $defaultRange): static
    {
        $this->defaultRange = $defaultRange;

        return $this;
    }

    /**
     * The ranges the viewer may ask for. A widget without ranges always shows all time.
     *
     * @return array<int, DateRange>
     */
    protected function availableRanges(): array
    {
        return $this->ranges === [] ? [DateRange::AllTime] : $this->ranges;
    }

    protected function initialRange(): DateRange
    {
        $ranges = $this->availableRanges();

        return $this->defaultRange !== null && in_array($this->defaultRange, $ranges, true) ? $this->defaultRange : $ranges[0];
    }

    /**
     * The range in validated parameters, or the initial one.
     *
     * @param  array<string, mixed>  $parameters
     */
    protected function chosenRange(array $parameters): DateRange
    {
        return is_string($parameters['range'] ?? null) ? DateRange::from($parameters['range']) : $this->initialRange();
    }

    /**
     * @return array{range: array<int, mixed>}
     */
    protected function rangeRules(): array
    {
        return [
            'range' => ['nullable', Rule::in(array_map(fn (DateRange $range): string => $range->value, $this->availableRanges()))],
        ];
    }

    /**
     * @return array{ranges: array<int, array{value: string, label: string}>, default_range: string}
     */
    protected function rangeMeta(): array
    {
        return [
            'ranges' => array_map(fn (DateRange $range): array => [
                'value' => $range->value,
                'label' => (string) __('admin::ui.'.$range->labelKey()),
            ], $this->ranges),
            'default_range' => $this->initialRange()->value,
        ];
    }
}
