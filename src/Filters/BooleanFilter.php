<?php

namespace WebtopUs\Admin\Filters;

use Illuminate\Database\Eloquent\Builder;

/**
 * Filters by yes or no. Leaving it on Any shows every record.
 */
class BooleanFilter extends Filter
{
    public const TRUE_VALUES = ['1', 'true'];

    public const FALSE_VALUES = ['0', 'false'];

    public function component(): string
    {
        return 'boolean';
    }

    public function rules(): array
    {
        return ['' => ['string', 'in:'.implode(',', [...self::TRUE_VALUES, ...self::FALSE_VALUES])]];
    }

    public function prepare(mixed $value): mixed
    {
        return in_array((string) $value, self::TRUE_VALUES, true);
    }

    public function apply(Builder $query, mixed $value): Builder
    {
        return $query->where($this->qualifiedColumn($query), (bool) $value);
    }

    public function valueLabel(mixed $value): ?string
    {
        return (string) __($this->prepare($value) ? 'admin::ui.yes' : 'admin::ui.no');
    }
}
