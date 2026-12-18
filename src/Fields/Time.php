<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date as DateFactory;
use InvalidArgumentException;

/**
 * A time of day, stored as H:i:s in a time column and sent as H:i, or H:i:s with seconds.
 */
class Time extends Field
{
    private const TIME_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d$/';

    private bool $hasSeconds = false;

    private int $minuteStep = 1;

    private ?string $min = null;

    private ?string $max = null;

    public function component(): string
    {
        return 'time';
    }

    /**
     * Let people choose seconds too.
     */
    public function withSeconds(bool $hasSeconds = true): static
    {
        $this->hasSeconds = $hasSeconds;

        return $this;
    }

    /**
     * Only allow minutes on this step, such as 15 for :00, :15, :30 and :45.
     *
     * @throws InvalidArgumentException When the step does not divide an hour.
     */
    public function minuteStep(int $minuteStep): static
    {
        if ($minuteStep < 1 || 60 % $minuteStep !== 0) {
            throw new InvalidArgumentException("The minute step must divide an hour, such as 5, 15 or 30, [{$minuteStep}] given.");
        }

        $this->minuteStep = $minuteStep;

        return $this;
    }

    /**
     * Set the earliest time allowed, as H:i.
     */
    public function min(string $min): static
    {
        $this->min = $this->checkedLimit($min);

        return $this;
    }

    /**
     * Set the latest time allowed, as H:i.
     */
    public function max(string $max): static
    {
        $this->max = $this->checkedLimit($max);

        return $this;
    }

    public function meta(): array
    {
        return [
            'with_seconds' => $this->hasSeconds,
            'minute_step' => $this->minuteStep,
            'min' => $this->min,
            'max' => $this->max,
        ];
    }

    /**
     * Send the format the input expects, from a time string or a cast date.
     */
    public function resolve(Model $record): ?string
    {
        $value = parent::resolve($record);

        if ($value instanceof DateTimeInterface) {
            return $value->format($this->inputFormat());
        }

        if (! is_string($value) || preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?/', $value, $parts) !== 1) {
            return null;
        }

        $time = sprintf('%02d:%s', (int) $parts[1], $parts[2]);

        return $this->hasSeconds ? $time.':'.($parts[3] ?? '00') : $time;
    }

    /**
     * Store the validated time with seconds, as a time column expects.
     */
    public function fill(Model $record, mixed $value): void
    {
        if (! is_string($value) || $value === '') {
            parent::fill($record, null);

            return;
        }

        parent::fill($record, DateFactory::createFromFormat('!'.$this->inputFormat(), $value)?->format('H:i:s'));
    }

    protected function typeRules(): array
    {
        return [
            'date_format:'.$this->inputFormat(),
            ...($this->min === null ? [] : ['after_or_equal:'.$this->limitInInputFormat($this->min)]),
            ...($this->max === null ? [] : ['before_or_equal:'.$this->limitInInputFormat($this->max)]),
            ...($this->minuteStep === 1 ? [] : [$this->minuteStepRule()]),
        ];
    }

    /**
     * A time is the same in every language.
     */
    protected function supportsTranslations(): bool
    {
        return false;
    }

    private function inputFormat(): string
    {
        return $this->hasSeconds ? 'H:i:s' : 'H:i';
    }

    /**
     * Limits are set as H:i, so with seconds they gain :00 to parse in the same format as the value.
     */
    private function limitInInputFormat(string $limit): string
    {
        return $this->hasSeconds ? $limit.':00' : $limit;
    }

    /**
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function minuteStepRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $minutes = is_string($value) && preg_match('/^\d{2}:(\d{2})/', $value, $parts) === 1 ? (int) $parts[1] : null;

            if ($minutes !== null && $minutes % $this->minuteStep !== 0) {
                $fail(__('admin::ui.time_minute_step', ['step' => $this->minuteStep]));
            }
        };
    }

    /**
     * @throws InvalidArgumentException When the limit is not a time such as 09:00.
     */
    private function checkedLimit(string $limit): string
    {
        if (preg_match(self::TIME_PATTERN, $limit) !== 1) {
            throw new InvalidArgumentException("A time limit must look like 09:00, [{$limit}] given.");
        }

        return $limit;
    }
}
