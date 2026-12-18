<?php

namespace WebtopUs\Admin\Widgets;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Widgets\Concerns\AggregatesResource;
use WebtopUs\Admin\Widgets\Concerns\FormatsNumbers;
use WebtopUs\Admin\Widgets\Concerns\HasRanges;

/**
 * A card with one number, optionally compared with the previous period.
 *
 * The number comes from an aggregate over a resource, such as count() or sum(), which always
 * reads through the resource's query() and needs its viewAny ability, or from value().
 */
class Metric extends Widget
{
    use AggregatesResource;
    use FormatsNumbers;
    use HasRanges;

    protected string $width = '1/4';

    private bool $isCompared = true;

    private bool $isLowerBetter = false;

    private ?string $color = null;

    private ?string $link = null;

    /**
     * Compute the number with a callback, called once for the current period and once for the previous one.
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
     * Show the number alone, without the change from the previous period.
     */
    public function withoutComparison(): static
    {
        $this->isCompared = false;

        return $this;
    }

    /**
     * Show a fall as good news, for numbers such as refunds or errors.
     */
    public function lowerIsBetter(bool $isLowerBetter = true): static
    {
        $this->isLowerBetter = $isLowerBetter;

        return $this;
    }

    /**
     * Colour the icon, with a colour from Select::BADGE_COLORS.
     *
     * @throws InvalidArgumentException For any other colour.
     */
    public function color(string $color): static
    {
        $this->color = self::checkedColor($color);

        return $this;
    }

    /**
     * Link the card to a resource's list, by its class, or to a URL.
     *
     * A resource link is left out for users who may not list that resource. A URL must be
     * relative or use http or https, so a javascript: link can never reach the page.
     *
     * @param  class-string<AdminResource>|string  $link
     *
     * @throws InvalidArgumentException For a URL with any other scheme.
     */
    public function link(string $link): static
    {
        $this->link = is_subclass_of($link, AdminResource::class) ? $link : self::checkedUrl($link);

        return $this;
    }

    public function component(): string
    {
        return 'metric';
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
     * @return array{value: int|float|null, previous: int|float|null, change: float|null, range: string}
     *
     * @throws LogicException When the metric has neither an aggregate nor a value callback.
     */
    public function data(array $parameters): array
    {
        $range = $this->chosenRange($parameters);
        $value = $this->computeValue($range->period(), $range);
        $previousPeriod = $this->isCompared ? $range->previousPeriod() : null;
        $previous = $previousPeriod === null ? null : $this->computeValue($previousPeriod, $range);

        return [
            'value' => $value,
            'previous' => $previous,
            'change' => Change::between($value, $previous),
            'range' => $range->value,
        ];
    }

    public function meta(): array
    {
        return [
            ...$this->rangeMeta(),
            'compared' => $this->isCompared,
            'lower_is_better' => $this->isLowerBetter,
            ...$this->numberMeta(),
            'color' => $this->color,
            'link' => $this->resolvedLink(),
        ];
    }

    /**
     * A resource link becomes the list's route, and is dropped for users who may not list it.
     *
     * @return array{type: 'resource', resource: string}|array{type: 'url', url: string}|null
     */
    private function resolvedLink(): ?array
    {
        if ($this->link === null) {
            return null;
        }

        if (! is_subclass_of($this->link, AdminResource::class)) {
            return ['type' => 'url', 'url' => $this->link];
        }

        $resource = app(Admin::class)->findResource($this->link::uriKey());

        return $resource !== null && $resource->permits('viewAny')
            ? ['type' => 'resource', 'resource' => $this->link::uriKey()]
            : null;
    }
}
