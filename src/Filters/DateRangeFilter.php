<?php

namespace WebtopUs\Admin\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Filters a date or datetime column from one day to another. Both days are included, and either may be left open.
 */
class DateRangeFilter extends Filter
{
    public const DATE_FORMAT = 'Y-m-d';

    public function component(): string
    {
        return 'date-range';
    }

    public function rules(): array
    {
        return [
            '' => ['array:from,to'],
            'from' => ['nullable', 'date_format:'.self::DATE_FORMAT],
            'to' => ['nullable', 'date_format:'.self::DATE_FORMAT],
        ];
    }

    public function apply(Builder $query, mixed $value): Builder
    {
        $column = $this->qualifiedColumn($query);

        return $query
            ->when($value['from'] ?? null, fn (Builder $range, string $from): Builder => $range->whereDate($column, '>=', $from))
            ->when($value['to'] ?? null, fn (Builder $range, string $to): Builder => $range->whereDate($column, '<=', $to));
    }

    public function valueLabel(mixed $value): ?string
    {
        $from = $this->formatted($value['from'] ?? null);
        $to = $this->formatted($value['to'] ?? null);

        return match (true) {
            $from !== null && $to !== null => (string) __('admin::ui.filter_between', ['from' => $from, 'to' => $to]),
            $from !== null => (string) __('admin::ui.filter_from_date', ['date' => $from]),
            $to !== null => (string) __('admin::ui.filter_until_date', ['date' => $to]),
            default => null,
        };
    }

    private function formatted(mixed $date): ?string
    {
        if (! is_string($date) || $date === '') {
            return null;
        }

        return Carbon::createFromFormat(self::DATE_FORMAT, $date)?->translatedFormat('j M Y');
    }
}
