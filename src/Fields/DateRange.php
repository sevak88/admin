<?php

namespace WebtopUs\Admin\Fields;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date as DateFactory;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Support\NotBeforeStart;

/**
 * A first and a last date in two columns, such as starts_on and ends_on, chosen in one calendar.
 *
 * The attribute is the first column, and endsAt() names the second. The value
 * is {start, end}, or null when both are empty.
 */
class DateRange extends Field
{
    private ?string $endAttribute = null;

    private bool $hasTime = false;

    private bool $isOpenEnded = false;

    private ?string $min = null;

    private ?string $max = null;

    public function component(): string
    {
        return 'date-range';
    }

    /**
     * Set the column of the last date.
     *
     * @throws InvalidArgumentException When it is the column of the first one.
     */
    public function endsAt(string $endAttribute): static
    {
        if ($endAttribute === $this->attribute) {
            throw new InvalidArgumentException("The [{$this->attribute}] date range needs another column for its end.");
        }

        $this->endAttribute = $endAttribute;

        return $this;
    }

    /**
     * Choose times too, and store both as date and time.
     */
    public function withTime(bool $hasTime = true): static
    {
        $this->hasTime = $hasTime;

        return $this;
    }

    /**
     * Let the range have no end, such as a price that holds until further notice.
     */
    public function openEnded(bool $isOpenEnded = true): static
    {
        $this->isOpenEnded = $isOpenEnded;

        return $this;
    }

    /**
     * Set the first day allowed, as Y-m-d.
     */
    public function min(string $min): static
    {
        $this->min = $this->checkedLimit($min);

        return $this;
    }

    /**
     * Set the last day allowed, as Y-m-d.
     */
    public function max(string $max): static
    {
        $this->max = $this->checkedLimit($max);

        return $this;
    }

    public function meta(): array
    {
        return ['with_time' => $this->hasTime, 'open_ended' => $this->isOpenEnded, 'min' => $this->min, 'max' => $this->max];
    }

    /**
     * @throws LogicException When endsAt() was never called.
     */
    public function forResource(AdminResource $resource): static
    {
        $this->endColumn();

        return $this;
    }

    public function writtenAttributes(): array
    {
        return [$this->attribute, $this->endColumn()];
    }

    /**
     * @return array{start: string|null, end: string|null}|null
     */
    public function resolve(Model $record): ?array
    {
        $start = $this->read($record->getAttribute($this->attribute));
        $end = $this->read($record->getAttribute($this->endColumn()));

        return $start === null && $end === null ? null : ['start' => $start, 'end' => $end];
    }

    public function fill(Model $record, mixed $value): void
    {
        $value = is_array($value) ? $value : [];

        $record->setAttribute($this->attribute, $this->stored($value['start'] ?? null));
        $record->setAttribute($this->endColumn(), $this->stored($value['end'] ?? null));
    }

    /**
     * A required range needs both dates, or only the first when it is open-ended. Any other range may be empty, but not half chosen.
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        $isRequired = in_array('required', $this->rulesFor($context, $record), true);
        $path = $this->attribute;
        $presence = fn (string $other): string => $isRequired ? 'required' : "required_with:{$path}.{$other}";

        $limits = [
            'date_format:'.$this->inputFormat(),
            ...($this->min === null ? [] : ["after_or_equal:{$this->min}"]),
            // With times, the whole last day counts.
            ...($this->max === null ? [] : ['before:'.DateFactory::parse($this->max)->addDay()->format('Y-m-d')]),
        ];

        return [
            ...parent::validationRules($context, $record),
            "{$path}.start" => ['bail', 'nullable', $presence('end'), 'string', ...$limits],
            "{$path}.end" => [
                'bail', 'nullable', ...($this->isOpenEnded ? [] : [$presence('start')]), 'string', ...$limits,
                new NotBeforeStart("{$path}.start", __('admin::ui.date_range_start_of', ['field' => $this->label])),
            ],
        ];
    }

    public function validationAttributes(): array
    {
        return [
            ...parent::validationAttributes(),
            "{$this->attribute}.start" => __('admin::ui.date_range_start_of', ['field' => $this->label]),
            "{$this->attribute}.end" => __('admin::ui.date_range_end_of', ['field' => $this->label]),
        ];
    }

    /**
     * Export both dates in one cell. An open range ends with the dash.
     */
    public function exportValue(Model $record): ?string
    {
        $range = $this->resolve($record);

        return $range === null ? null : trim(str_replace('T', ' ', "{$range['start']} – {$range['end']}"));
    }

    protected function typeRules(): array
    {
        return ['array:start,end'];
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * Two columns need a record of their own.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    private function inputFormat(): string
    {
        return $this->hasTime ? 'Y-m-d\TH:i' : 'Y-m-d';
    }

    private function read(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return ($value instanceof DateTimeInterface ? $value : DateFactory::parse($value))->format($this->inputFormat());
    }

    private function stored(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? DateFactory::parse($value)->format($this->hasTime ? 'Y-m-d H:i:s' : 'Y-m-d') : null;
    }

    private function endColumn(): string
    {
        return $this->endAttribute ?? throw new LogicException("The [{$this->attribute}] date range needs the column of its last date. Call endsAt() on it.");
    }

    /**
     * @throws InvalidArgumentException When the limit is not a date such as 2026-11-29.
     */
    private function checkedLimit(string $limit): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $limit) !== 1 || ! checkdate((int) substr($limit, 5, 2), (int) substr($limit, 8, 2), (int) substr($limit, 0, 4))) {
            throw new InvalidArgumentException("A date limit must look like 2026-11-29, [{$limit}] given.");
        }

        return $limit;
    }
}
