<?php

namespace WebtopUs\Admin\Fields;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use LogicException;

class Select extends Field
{
    /** Colours a badge can use, each with a light and a dark theme token in admin.css. */
    public const BADGE_COLORS = ['gray', 'blue', 'green', 'red', 'amber', 'purple'];

    /** @var array<int|string, string>|Closure(): array<int|string, string> */
    private array|Closure $options = [];

    private bool $isMultiple = false;

    private SelectDisplay $display = SelectDisplay::Dropdown;

    private bool $isInline = false;

    /** @var array<int|string, string>|Closure(): array<int|string, string> */
    private array|Closure $descriptions = [];

    /** @var array<int|string, string> */
    private array $badgeColors = [];

    public function component(): string
    {
        return 'select';
    }

    /**
     * Set the choices, as value => label pairs.
     *
     * @param  array<int|string, string>|Closure(): array<int|string, string>  $options
     */
    public function options(array|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * Allow several choices, stored as a JSON list of keys.
     *
     * The column must be JSON, or the model needs an array cast. The create
     * form starts with no choices unless a default is set.
     */
    public function multiple(bool $isMultiple = true): static
    {
        $this->isMultiple = $isMultiple;

        if ($isMultiple && $this->defaultValue === null) {
            $this->defaultValue = [];
        }

        if (! $isMultiple && $this->defaultValue === []) {
            $this->defaultValue = null;
        }

        return $this;
    }

    /**
     * Build the options from a backed enum, as value => label.
     *
     * A case is labelled by its label() method when the enum has one, or by
     * its name in words, so `VeryHigh` becomes `Very High`.
     *
     * @param  class-string  $enumClass
     *
     * @throws InvalidArgumentException When the class is not a backed enum.
     */
    public function enum(string $enumClass): static
    {
        if (! is_subclass_of($enumClass, BackedEnum::class)) {
            throw new InvalidArgumentException("[{$enumClass}] is not a backed enum, so it cannot provide select options.");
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
     * Show every option as a radio button. Only one choice is allowed.
     */
    public function radio(): static
    {
        $this->display = SelectDisplay::Radio;

        return $this;
    }

    /**
     * Show every option as a checkbox, which allows several choices.
     */
    public function checkboxes(): static
    {
        $this->display = SelectDisplay::Checkboxes;

        return $this->multiple();
    }

    /**
     * Show the options as a row of buttons, for one choice or, with multiple(), several.
     */
    public function buttons(): static
    {
        $this->display = SelectDisplay::Buttons;

        return $this;
    }

    /**
     * Lay out radios or checkboxes in a row instead of a column.
     */
    public function inline(bool $isInline = true): static
    {
        $this->isInline = $isInline;

        return $this;
    }

    /**
     * Show a line of text under each radio or checkbox, as value => text.
     *
     * @param  array<int|string, string>|Closure(): array<int|string, string>  $descriptions
     */
    public function descriptions(array|Closure $descriptions): static
    {
        $this->descriptions = $descriptions;

        return $this;
    }

    /**
     * Colour the badges on lists and the detail page, as value => colour from BADGE_COLORS.
     *
     * @param  array<int|string, string>  $badgeColors
     *
     * @throws InvalidArgumentException When a colour is not in the palette.
     */
    public function badges(array $badgeColors): static
    {
        foreach ($badgeColors as $color) {
            if (! in_array($color, self::BADGE_COLORS, true)) {
                throw new InvalidArgumentException("Badge colour [{$color}] is not one of: ".implode(', ', self::BADGE_COLORS).'.');
            }
        }

        $this->badgeColors = $badgeColors;

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->isMultiple;
    }

    /**
     * A list of keys in a JSON column cannot be ordered or matched by label.
     */
    public function isSortable(): bool
    {
        return ! $this->isMultiple && parent::isSortable();
    }

    public function isSearchable(): bool
    {
        return ! $this->isMultiple && parent::isSearchable();
    }

    public function resolve(Model $record): mixed
    {
        $value = parent::resolve($record);

        if (! $this->isMultiple) {
            return $value instanceof BackedEnum ? $value->value : $value;
        }

        return array_map(
            fn (mixed $choice): mixed => $choice instanceof BackedEnum ? $choice->value : $choice,
            $this->storedList($value),
        );
    }

    /**
     * Store several choices once each, in the order they were picked.
     */
    public function fill(Model $record, mixed $value): void
    {
        if (! $this->isMultiple) {
            parent::fill($record, $value);

            return;
        }

        $choices = array_values(array_unique(is_array($value) ? $value : [], SORT_REGULAR));

        $record->setAttribute(
            $this->attribute,
            $record->hasCast($this->attribute) ? $choices : json_encode($choices, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * Options are sent as a list, because JavaScript reorders numeric object keys.
     *
     * @throws LogicException When the display cannot hold the number of choices.
     */
    public function meta(): array
    {
        if ($this->display === SelectDisplay::Radio && $this->isMultiple) {
            throw new LogicException("The [{$this->attribute}] select allows several choices, so use checkboxes() or buttons() instead of radio().");
        }

        if ($this->display === SelectDisplay::Checkboxes && ! $this->isMultiple) {
            throw new LogicException("The [{$this->attribute}] select allows one choice, so use radio() or buttons() instead of checkboxes().");
        }

        $descriptions = $this->descriptions instanceof Closure ? ($this->descriptions)() : $this->descriptions;
        $options = [];

        foreach ($this->resolveOptions() as $value => $label) {
            $options[] = [
                'value' => $value,
                'label' => $label,
                'description' => $descriptions[$value] ?? null,
                'color' => $this->badgeColors[$value] ?? null,
            ];
        }

        return [
            'options' => $options,
            'multiple' => $this->isMultiple,
            'display' => $this->display->value,
            'inline' => $this->isInline,
        ];
    }

    /**
     * Check every choice of a multiple select against the options.
     *
     * Host rules apply to the whole list, so `max:3` limits the number of choices.
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        $rules = parent::validationRules($context, $record);

        if ($this->isMultiple) {
            $rules["{$this->attribute}.*"] = ['distinct', Rule::in($this->allowedValues())];
        }

        return $rules;
    }

    public function validationAttributes(): array
    {
        $attributes = parent::validationAttributes();

        if ($this->isMultiple) {
            $attributes["{$this->attribute}.*"] = $this->label;
        }

        return $attributes;
    }

    protected function typeRules(): array
    {
        return $this->isMultiple ? ['array'] : [Rule::in($this->allowedValues())];
    }

    /**
     * Get the option keys a submitted choice may have.
     *
     * @return array<int, int|string>
     */
    protected function allowedValues(): array
    {
        return array_keys($this->resolveOptions());
    }

    /**
     * Get the text of every value the field may show, for exports. The default is the options.
     *
     * @return array<int|string, string>
     */
    protected function valueLabels(): array
    {
        return $this->resolveOptions();
    }

    /**
     * @return array<int|string, string>
     */
    protected function resolveOptions(): array
    {
        return $this->options instanceof Closure ? ($this->options)() : $this->options;
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * Export the option text, not the stored key, with several choices joined by commas.
     */
    public function exportValue(Model $record): string|int|float|bool|null
    {
        $options = $this->valueLabels();
        $resolved = $this->resolve($record);
        $labels = [];

        foreach ($this->isMultiple && is_array($resolved) ? $resolved : [$resolved] as $choice) {
            if (is_int($choice) || (is_string($choice) && $choice !== '')) {
                $labels[] = (string) ($options[$choice] ?? $choice);
            }
        }

        return $labels === [] ? null : implode(', ', $labels);
    }
}
