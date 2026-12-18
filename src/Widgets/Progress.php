<?php

namespace WebtopUs\Admin\Widgets;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Widgets\Concerns\AggregatesResource;
use WebtopUs\Admin\Widgets\Concerns\FormatsNumbers;
use WebtopUs\Admin\Widgets\Concerns\HasRanges;

/**
 * A value against a target, such as this month's sales against a goal, shown as a bar.
 */
class Progress extends Widget
{
    use AggregatesResource;
    use FormatsNumbers;
    use HasRanges;

    protected string $width = '1/4';

    /** @var int|float|(Closure(Period, DateRange): (int|float|string|null))|null */
    private int|float|Closure|null $target = null;

    private ?string $color = null;

    /**
     * Compute the value with a callback, which receives the period and the range.
     *
     * @param  Closure(Period, DateRange): (int|float|string|null)  $valueCallback
     */
    public function value(Closure $valueCallback): static
    {
        $this->valueCallback = $valueCallback;
        $this->resourceClass = null;
        $this->aggregate = null;

        return $this;
    }

    /**
     * Set the goal, as a number above zero, or a callback receiving the period and the range.
     *
     * @param  int|float|Closure(Period, DateRange): (int|float|string|null)  $target
     *
     * @throws InvalidArgumentException For a number of zero or less.
     */
    public function target(int|float|Closure $target): static
    {
        if (! $target instanceof Closure && $target <= 0) {
            throw new InvalidArgumentException('A progress target must be above zero.');
        }

        $this->target = $target;

        return $this;
    }

    /**
     * Colour the bar, with a colour from Select::BADGE_COLORS. Defaults to green once the target is met.
     *
     * @throws InvalidArgumentException For any other colour.
     */
    public function color(string $color): static
    {
        $this->color = self::checkedColor($color);

        return $this;
    }

    public function component(): string
    {
        return 'progress';
    }

    public function isVisibleTo(Authenticatable $user): bool
    {
        return parent::isVisibleTo($user) && $this->canReadResource($user);
    }

    public function dataRules(): array
    {
        return $this->rangeRules();
    }

    /**
     * @return array{value: int|float|null, target: int|float|null, percent: float|null, range: string}
     *
     * @throws LogicException Without a target, or without an aggregate or value callback.
     */
    public function data(array $parameters): array
    {
        if ($this->target === null) {
            throw new LogicException("The [{$this->key}] progress widget needs target().");
        }

        $range = $this->chosenRange($parameters);
        $period = $range->period();
        $value = $this->computeValue($period, $range);
        $target = $this->target instanceof Closure ? $this->toNumber(($this->target)($period, $range)) : $this->target;

        return [
            'value' => $value,
            'target' => $target,
            'percent' => $value === null || $target === null || $target <= 0 ? null : round($value / $target * 100, 1),
            'range' => $range->value,
        ];
    }

    public function meta(): array
    {
        return [
            ...$this->rangeMeta(),
            ...$this->numberMeta(),
            'color' => $this->color,
        ];
    }
}
