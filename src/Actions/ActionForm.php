<?php

namespace Sevak88\Admin\Actions;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Sevak88\Admin\Fields\Field;
use Sevak88\Admin\Fields\FieldContext;
use Sevak88\Admin\Fields\LayoutElement;
use Sevak88\Admin\Fields\RepeaterItem;
use Sevak88\Admin\Support\FieldConditions;
use Sevak88\Admin\Support\FormLayout;

/**
 * The fields an action asks for before it runs.
 *
 * They belong to no record: each reads and writes an in-memory item, as a
 * repeater's sub-fields do, so its own rules and cleaning apply.
 *
 * @internal
 */
final class ActionForm
{
    /** @var list<Field> */
    private array $fields = [];

    /**
     * @param  array<int, mixed>  $items
     * @param  string  $owner  The action's name, for messages.
     *
     * @throws InvalidArgumentException When the list is empty or holds anything but fields and layout.
     * @throws LogicException When a field cannot work without a record.
     */
    public function __construct(private readonly array $items, private readonly string $owner)
    {
        if ($items === []) {
            throw new InvalidArgumentException("{$owner} needs at least one field.");
        }

        foreach ($items as $item) {
            if (! $item instanceof Field && ! $item instanceof LayoutElement) {
                throw new InvalidArgumentException("{$owner} can only ask for fields, sections, columns, headings and notes.");
            }
        }

        /** @var array<int, Field|LayoutElement> $items */
        FormLayout::eachField($items, function (Field $field, ?string $tabKey, $condition): void {
            $this->fields[] = $field->inTab(null)->inLayout($condition);
        });

        $this->check();
        FieldConditions::check($this->fields, $owner);
        FieldConditions::checkElements(FormLayout::elements($items), $this->fields, $owner);
    }

    /**
     * Describe the form, with the values it starts with.
     *
     * @param  array<array-key, mixed>  $filled  Values from fillUsing(), as a model would hold them.
     * @return array{fields: list<array<string, mixed>>, layout: list<array<string, mixed>>, values: array<string, mixed>}
     *
     * @throws LogicException When fillUsing() names an attribute no field has.
     */
    public function definition(array $filled): array
    {
        $unknown = array_diff(array_keys($filled), $this->attributes());

        if ($unknown !== []) {
            throw new LogicException("{$this->owner} fills [".implode(', ', $unknown).'], but none of its fields has that attribute.');
        }

        $item = $this->item();
        $values = [];
        $definitions = [];

        foreach ($this->fields as $field) {
            $definition = $field->toDefinition();
            $definitions[] = $definition;
            $values[$field->attribute] = $definition['default'];

            if (array_key_exists($field->attribute, $filled)) {
                $value = $filled[$field->attribute];
                $item->setAttribute($field->attribute, $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value);
                $values[$field->attribute] = $field->resolve($item);
            }
        }

        /** @var array<int, Field|LayoutElement> $items */
        $items = $this->items;

        return ['fields' => $definitions, 'layout' => FormLayout::nodes($items), 'values' => $values];
    }

    /**
     * Validate submitted values, and get one for every field, as it would be stored.
     *
     * A field hidden by its condition is not validated, and is null.
     *
     * @param  array<array-key, mixed>  $submitted
     * @param  Model|null  $record  The record a rule closure gets.
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $submitted, ?Model $record): array
    {
        $hidden = FieldConditions::hiddenAttributes(
            $this->fields,
            fn (Field $field): mixed => array_key_exists($field->attribute, $submitted) ? $submitted[$field->attribute] : $field->startingValue(),
        );

        $shown = array_filter($this->fields, fn (Field $field): bool => ! in_array($field->attribute, $hidden, true));
        $rules = [];
        $names = [];

        foreach ($shown as $field) {
            $rules = [...$rules, ...$field->validationRules(FieldContext::Create, $record)];
            $names = [...$names, ...$field->validationAttributes()];
        }

        $validated = Validator::make($submitted, $rules, [], $names)->validate();
        $item = $this->item();

        foreach ($shown as $field) {
            $field->fill($item, $validated[$field->attribute] ?? null);
        }

        return [...array_fill_keys($this->attributes(), null), ...$item->values()];
    }

    /**
     * Describe the values for the history, as people read them, without empty ones.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{label: string, value: string}>
     */
    public function describe(array $data): array
    {
        $item = $this->item();

        foreach ($data as $attribute => $value) {
            $item->setAttribute($attribute, $value);
        }

        $described = [];

        foreach ($this->fields as $field) {
            $value = ($data[$field->attribute] ?? null) === null || ! $field->isExportable() ? null : $field->exportValue($item);

            // A price exports as a number, so spreadsheets can add it up. People read its decimals.
            $resolved = is_float($value) ? $field->resolve($item) : null;
            $value = is_string($resolved) ? $resolved : $value;

            if ($value !== null && $value !== '') {
                $described[] = ['label' => $field->label, 'value' => is_bool($value) ? (string) __($value ? 'admin::ui.yes' : 'admin::ui.no') : (string) $value];
            }
        }

        return $described;
    }

    private function item(): RepeaterItem
    {
        return RepeaterItem::withAttributes($this->attributes());
    }

    /**
     * @return list<string>
     */
    private function attributes(): array
    {
        return array_map(fn (Field $field): string => $field->attribute, $this->fields);
    }

    private function check(): void
    {
        $attributes = $this->attributes();

        foreach ($this->fields as $index => $field) {
            $name = "[{$field->attribute}] in {$this->owner}";

            if (! $field->worksWithoutRecord()) {
                throw new LogicException($field::class." fields cannot be asked for by an action, so {$name} is not allowed.");
            }

            if ($field->dependencies() !== []) {
                throw new LogicException("Field {$name} cannot use dependsOn().");
            }

            if ($field->isTranslatable()) {
                throw new LogicException("Field {$name} cannot be translatable.");
            }

            if (! $field->isWritableOn(FieldContext::Create)) {
                throw new LogicException("Field {$name} cannot be read-only or hidden on a form.");
            }

            if (array_search($field->attribute, $attributes, true) !== $index) {
                throw new LogicException("Field {$name} is listed more than once.");
            }
        }
    }
}
