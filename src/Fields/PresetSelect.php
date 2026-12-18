<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A select whose options the package provides, such as Country, narrowed and ordered by the host.
 */
abstract class PresetSelect extends Select
{
    /** @var array<int, int|string>|null */
    private ?array $only = null;

    /** @var array<int, int|string> */
    private array $except = [];

    /** @var array<int, int|string> */
    private array $first = [];

    /** @var array<int|string, string> */
    private array $added = [];

    /** @var array<int, int|string> */
    private array $storedValues = [];

    /**
     * Get every option of this type, as value => label, in the order it is listed.
     *
     * @return array<int|string, string>
     */
    abstract protected function presetOptions(): array;

    /**
     * Offer only these values.
     *
     * @param  array<int, int|string>  $values
     */
    public function only(array $values): static
    {
        $this->only = array_values($values);

        return $this;
    }

    /**
     * Offer every value but these.
     *
     * @param  array<int, int|string>  $values
     */
    public function except(array $values): static
    {
        $this->except = array_values($values);

        return $this;
    }

    /**
     * List these values first, in this order.
     *
     * @param  array<int, int|string>  $values
     */
    public function first(array $values): static
    {
        $this->first = array_values($values);

        return $this;
    }

    /**
     * Offer more values after the built-in ones, as value => label, or rename a built-in one.
     *
     * @param  array<int|string, string>  $options
     */
    public function add(array $options): static
    {
        $this->added = $options + $this->added;

        return $this;
    }

    /**
     * @throws LogicException Always, because the package provides the options.
     */
    public function options(array|Closure $options): static
    {
        throw new LogicException(static::class.' provides its own options. Use only(), except(), first() or add() to change them.');
    }

    /**
     * A value the record already holds stays allowed, so narrowing the list never blocks saving other fields.
     *
     * A field with dependsOn() accepts only what it offers.
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        $this->storedValues = $record !== null && $this->dependencies() === [] && array_key_exists($this->attribute, $record->getAttributes())
            ? $this->scalarValues($this->resolve($record))
            : [];

        return parent::validationRules($context, $record);
    }

    /**
     * Name values that are no longer offered, such as a country left out later.
     *
     * @return array<int|string, string>|null
     */
    public function resolveLabel(Model $record): ?array
    {
        $missing = array_diff($this->scalarValues($this->resolve($record)), array_keys($this->resolveOptions()));
        $labels = array_intersect_key($this->valueLabels(), array_flip($missing));

        return $labels === [] ? null : $labels;
    }

    /**
     * Whether the host changed which options are offered, or their order.
     */
    protected function isNarrowed(): bool
    {
        return $this->only !== null || $this->except !== [] || $this->first !== [];
    }

    protected function allowedValues(): array
    {
        return [...parent::allowedValues(), ...$this->storedValues];
    }

    protected function valueLabels(): array
    {
        return $this->added + $this->presetOptions();
    }

    protected function resolveOptions(): array
    {
        $options = array_replace($this->presetOptions(), $this->added);

        if ($this->only !== null) {
            $options = array_intersect_key($options, array_flip($this->only));
        }

        $options = array_diff_key($options, array_flip($this->except));
        $listedFirst = [];

        foreach ($this->first as $value) {
            if (isset($options[$value])) {
                $listedFirst[$value] = $options[$value];
            }
        }

        return $listedFirst + $options;
    }

    /**
     * @return array<int, int|string>
     */
    private function scalarValues(mixed $value): array
    {
        return array_values(array_filter(
            is_array($value) ? $value : [$value],
            fn (mixed $item): bool => is_int($item) || (is_string($item) && $item !== ''),
        ));
    }
}
