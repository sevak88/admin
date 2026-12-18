<?php

namespace WebtopUs\Admin\Filters;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Filters by one option, or with multiple() by any of several.
 */
class SelectFilter extends Filter
{
    /** @var array<array-key, string>|(Closure(): array<array-key, string>) */
    protected array|Closure $options = [];

    protected bool $isMultiple = false;

    public function component(): string
    {
        return 'select';
    }

    /**
     * Set the options, as value => label, or a closure returning them.
     *
     * @param  array<array-key, string>|(Closure(): array<array-key, string>)  $options
     */
    public function options(array|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * Build the options from a backed enum, labelled as Select::enum() labels them.
     *
     * @param  class-string  $enumClass
     *
     * @throws InvalidArgumentException When the class is not a backed enum.
     */
    public function enum(string $enumClass): static
    {
        if (! is_subclass_of($enumClass, BackedEnum::class)) {
            throw new InvalidArgumentException("[{$enumClass}] is not a backed enum, so it cannot provide filter options.");
        }

        return $this->options(function () use ($enumClass): array {
            $options = [];

            foreach ($enumClass::cases() as $case) {
                $options[$case->value] = method_exists($case, 'label') ? (string) $case->label() : Str::headline($case->name);
            }

            return $options;
        });
    }

    /**
     * Let people choose several options. A record matches when it has any of them.
     */
    public function multiple(bool $isMultiple = true): static
    {
        $this->isMultiple = $isMultiple;

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->isMultiple;
    }

    /**
     * @return array<array-key, string>
     */
    public function resolvedOptions(): array
    {
        return $this->options instanceof Closure ? ($this->options)() : $this->options;
    }

    public function rules(): array
    {
        $values = array_map('strval', array_keys($this->resolvedOptions()));

        if ($this->isMultiple) {
            return ['' => ['array', 'max:'.max(count($values), 1)], '*' => ['string', Rule::in($values)]];
        }

        return ['' => ['string', Rule::in($values)]];
    }

    public function prepare(mixed $value): mixed
    {
        if (! $this->isMultiple) {
            return $value;
        }

        return array_values(array_unique(array_filter((array) $value, fn (mixed $choice): bool => $choice !== null && $choice !== '')));
    }

    public function apply(Builder $query, mixed $value): Builder
    {
        return is_array($value)
            ? $query->whereIn($this->qualifiedColumn($query), $value)
            : $query->where($this->qualifiedColumn($query), $value);
    }

    public function valueLabel(mixed $value): ?string
    {
        $options = $this->resolvedOptions();

        return implode(', ', array_map(
            fn (mixed $choice): string => $options[$choice] ?? (string) $choice,
            (array) $this->prepare($value),
        ));
    }

    public function meta(): array
    {
        $options = [];

        foreach ($this->resolvedOptions() as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return ['options' => $options, 'multiple' => $this->isMultiple];
    }
}
