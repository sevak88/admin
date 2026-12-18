<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Concerns\HasAffixes;

class Number extends Field
{
    use HasAffixes;

    private int|float|null $min = null;

    private int|float|null $max = null;

    private int|float|null $step = null;

    public function component(): string
    {
        return 'number';
    }

    public function min(int|float $min): static
    {
        $this->min = $min;

        return $this;
    }

    public function max(int|float $max): static
    {
        $this->max = $max;

        return $this;
    }

    public function step(int|float $step): static
    {
        $this->step = $step;

        return $this;
    }

    public function meta(): array
    {
        return ['min' => $this->min, 'max' => $this->max, 'step' => $this->step, ...$this->affixes()];
    }

    protected function typeRules(): array
    {
        return [
            'numeric',
            ...($this->min === null ? [] : ["min:{$this->min}"]),
            ...($this->max === null ? [] : ["max:{$this->max}"]),
        ];
    }

    /**
     * Export a number, so spreadsheets can calculate with it.
     */
    public function exportValue(Model $record): string|int|float|bool|null
    {
        $value = $this->inExportLocale($this->resolve($record));

        return is_numeric($value) ? $value + 0 : self::exportCell($value);
    }
}
