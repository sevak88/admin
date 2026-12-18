<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A year, stored as a whole number, newest first. The range is 100 years back to 10 ahead unless set.
 */
class Year extends PresetSelect
{
    private ?int $min = null;

    private ?int $max = null;

    /**
     * Set the first year offered.
     */
    public function min(int $min): static
    {
        $this->min = $min;

        return $this;
    }

    /**
     * Set the last year offered.
     */
    public function max(int $max): static
    {
        $this->max = $max;

        return $this;
    }

    /**
     * Read the stored year as a number, from an integer, a year or a text column.
     */
    public function resolve(Model $record): mixed
    {
        $value = parent::resolve($record);

        return is_string($value) && ctype_digit($value) ? (int) $value : $value;
    }

    /**
     * Export a number, so spreadsheets can sort it.
     */
    public function exportValue(Model $record): string|int|float|bool|null
    {
        $value = $this->resolve($record);

        return is_int($value) ? $value : parent::exportValue($record);
    }

    /**
     * @throws InvalidArgumentException When the first year is after the last.
     */
    protected function presetOptions(): array
    {
        $currentYear = (int) date('Y');
        $min = $this->min ?? min($currentYear - 100, $this->max ?? $currentYear);
        $max = $this->max ?? max($currentYear + 10, $min);

        if ($min > $max) {
            throw new InvalidArgumentException("The [{$this->attribute}] field's first year [{$min}] is after its last [{$max}].");
        }

        $options = [];

        foreach (range($max, $min) as $year) {
            $options[$year] = (string) $year;
        }

        return $options;
    }
}
