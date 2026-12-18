<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A number of stars from 1 to max(), stored as a whole number.
 */
class Rating extends Field
{
    private int $max = 5;

    public function component(): string
    {
        return 'rating';
    }

    /**
     * Set the number of stars, 5 unless set.
     *
     * @throws InvalidArgumentException When it is not between 2 and 10.
     */
    public function max(int $max): static
    {
        if ($max < 2 || $max > 10) {
            throw new InvalidArgumentException("A rating has 2 to 10 stars, [{$max}] given.");
        }

        $this->max = $max;

        return $this;
    }

    public function meta(): array
    {
        return ['max' => $this->max];
    }

    protected function typeRules(): array
    {
        return ['integer', "between:1,{$this->max}"];
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * Export a number, so spreadsheets can calculate with it.
     */
    public function exportValue(Model $record): string|int|float|bool|null
    {
        $value = $this->resolve($record);

        return is_numeric($value) ? $value + 0 : self::exportCell($value);
    }
}
