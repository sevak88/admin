<?php

namespace WebtopUs\Admin\Filters;

use Illuminate\Database\Eloquent\Builder;

/**
 * Filters a numeric column between a minimum and a maximum. Both are included, and either may be left open.
 */
class NumberRangeFilter extends Filter
{
    protected int|float|null $step = null;

    public function component(): string
    {
        return 'number-range';
    }

    /**
     * Set the step of the inputs, such as 0.01 for prices.
     */
    public function step(int|float $step): static
    {
        $this->step = $step;

        return $this;
    }

    public function rules(): array
    {
        return [
            '' => ['array:min,max'],
            'min' => ['nullable', 'numeric'],
            'max' => ['nullable', 'numeric'],
        ];
    }

    public function apply(Builder $query, mixed $value): Builder
    {
        $column = $this->qualifiedColumn($query);
        $minimum = $value['min'] ?? null;
        $maximum = $value['max'] ?? null;

        return $query
            ->when($minimum !== null && $minimum !== '', fn (Builder $range): Builder => $range->where($column, '>=', $minimum))
            ->when($maximum !== null && $maximum !== '', fn (Builder $range): Builder => $range->where($column, '<=', $maximum));
    }

    public function valueLabel(mixed $value): ?string
    {
        $minimum = $value['min'] ?? null;
        $maximum = $value['max'] ?? null;
        $hasMinimum = $minimum !== null && $minimum !== '';
        $hasMaximum = $maximum !== null && $maximum !== '';

        return match (true) {
            $hasMinimum && $hasMaximum => (string) __('admin::ui.filter_between', ['from' => $minimum, 'to' => $maximum]),
            $hasMinimum => (string) __('admin::ui.filter_at_least', ['value' => $minimum]),
            $hasMaximum => (string) __('admin::ui.filter_at_most', ['value' => $maximum]),
            default => null,
        };
    }

    public function meta(): array
    {
        return ['step' => $this->step];
    }
}
