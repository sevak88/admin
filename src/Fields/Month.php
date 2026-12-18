<?php

namespace WebtopUs\Admin\Fields;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A month of a year, sent as Y-m and stored as that text, or as its first day when the model casts the attribute to a date.
 */
class Month extends Field
{
    private const PATTERN = '/^[1-9]\d{3}-(0[1-9]|1[0-2])$/D';

    private const DATE_CASTS = ['date', 'datetime', 'custom_datetime', 'immutable_date', 'immutable_datetime', 'immutable_custom_datetime'];

    private ?string $min = null;

    private ?string $max = null;

    public function component(): string
    {
        return 'month';
    }

    /**
     * Set the first month allowed, as Y-m.
     */
    public function min(string $min): static
    {
        $this->min = $this->checkedLimit($min);

        return $this;
    }

    /**
     * Set the last month allowed, as Y-m.
     */
    public function max(string $max): static
    {
        $this->max = $this->checkedLimit($max);

        return $this;
    }

    public function meta(): array
    {
        return ['min' => $this->min, 'max' => $this->max];
    }

    /**
     * Read a month from text such as 2026-11 or 2026-11-01, or from a cast date.
     */
    public function resolve(Model $record): ?string
    {
        $value = parent::resolve($record);
        $month = $value instanceof DateTimeInterface ? $value->format('Y-m') : substr(is_string($value) ? $value : '', 0, 7);

        return preg_match(self::PATTERN, $month) === 1 ? $month : null;
    }

    public function fill(Model $record, mixed $value): void
    {
        if (! is_string($value) || $value === '') {
            parent::fill($record, null);

            return;
        }

        parent::fill($record, $record->hasCast($this->attribute, self::DATE_CASTS) ? "{$value}-01" : $value);
    }

    protected function typeRules(): array
    {
        return [
            'date_format:Y-m',
            'regex:'.self::PATTERN,
            ...($this->min === null ? [] : ["after_or_equal:{$this->min}"]),
            ...($this->max === null ? [] : ["before_or_equal:{$this->max}"]),
        ];
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * @throws InvalidArgumentException When the limit is not a month such as 2026-11.
     */
    private function checkedLimit(string $limit): string
    {
        if (preg_match(self::PATTERN, $limit) !== 1) {
            throw new InvalidArgumentException("A month limit must look like 2026-11, [{$limit}] given.");
        }

        return $limit;
    }
}
