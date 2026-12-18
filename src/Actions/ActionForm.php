<?php

namespace WebtopUs\Admin\Actions;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\BelongsToMany;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\LayoutElement;
use WebtopUs\Admin\Fields\RepeaterItem;
use WebtopUs\Admin\Support\FieldConditions;
use WebtopUs\Admin\Support\FormLayout;

/**
 * The fields an action asks for before it runs.
 *
 * They belong to no record: each reads and writes an in-memory item, as a
 * repeater's sub-fields do, so its own rules and cleaning apply. BelongsTo and
 * BelongsToMany fields are the exception: they choose records of their related
 * resource, and the handler gets the chosen models.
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
     * A relationship field takes a model, a key or a list of either, and only
     * records it offers are kept, with their titles in `labels`.
     *
     * @param  array<array-key, mixed>  $filled  Values from fillUsing(), as a model would hold them.
     * @return array{fields: list<array<string, mixed>>, layout: list<array<string, mixed>>, values: array<string, mixed>, labels: array<string, string|array<array-key, string>>}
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
        $labels = [];
        $definitions = [];

        foreach ($this->fields as $field) {
            $definition = $field->toDefinition();
            $definitions[] = $definition;
            $values[$field->attribute] = $definition['default'];

            if (array_key_exists($field->attribute, $filled) && self::choosesRecords($field)) {
                $chosen = $this->chosenRecords($field, $filled[$field->attribute]);
                $titles = $chosen->mapWithKeys(fn (Model $model): array => [$model->getKey() => (string) $field->relatedResource()->title($model)])->all();

                if ($field instanceof BelongsToMany) {
                    $values[$field->attribute] = $chosen->modelKeys();
                    $labels[$field->attribute] = $titles;
                } elseif ($chosen->isNotEmpty()) {
                    $values[$field->attribute] = $chosen->first()->getKey();
                    $labels[$field->attribute] = (string) reset($titles);
                }
            } elseif (array_key_exists($field->attribute, $filled)) {
                $value = $filled[$field->attribute];
                $item->setAttribute($field->attribute, $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value);
                $values[$field->attribute] = $field->resolve($item);
            }
        }

        /** @var array<int, Field|LayoutElement> $items */
        $items = $this->items;

        return ['fields' => $definitions, 'layout' => FormLayout::nodes($items), 'values' => $values, 'labels' => $labels];
    }

    /**
     * Get a field that chooses records of its related resource, for the route that lists its options.
     */
    public function recordChoice(string $attribute): BelongsTo|BelongsToMany|null
    {
        foreach ($this->fields as $field) {
            if ($field->attribute === $attribute && self::choosesRecords($field)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Validate submitted values, and get one for every field, as it would be stored.
     *
     * A field hidden by its condition is not validated, and is null. A BelongsTo
     * field gives the chosen model or null, and a BelongsToMany field an Eloquent
     * collection in the order chosen, both loaded through the related scope.
     *
     * @param  array<array-key, mixed>  $submitted
     * @param  Model|null  $record  The record a rule closure gets. Relationship fields get null, because the record is not theirs.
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
            $rules = [...$rules, ...$field->validationRules(FieldContext::Create, self::choosesRecords($field) ? null : $record)];
            $names = [...$names, ...$field->validationAttributes()];
        }

        $validated = Validator::make($submitted, $rules, [], $names)->validate();
        $item = $this->item();
        $chosen = [];

        foreach ($shown as $field) {
            $value = $validated[$field->attribute] ?? null;

            if (self::choosesRecords($field)) {
                $records = $this->chosenRecords($field, $value);
                $chosen[$field->attribute] = $field instanceof BelongsToMany ? $records : $records->first();
            } else {
                $field->fill($item, $value);
            }
        }

        return [...array_fill_keys($this->attributes(), null), ...$item->values(), ...$chosen];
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
        $choices = array_map(fn (Field $field): string => $field->attribute, array_filter($this->fields, self::choosesRecords(...)));

        foreach ($data as $attribute => $value) {
            if (! in_array($attribute, $choices, true)) {
                $item->setAttribute($attribute, $value);
            }
        }

        $described = [];

        foreach ($this->fields as $field) {
            if (self::choosesRecords($field)) {
                $value = $this->describeChoice($field, $data[$field->attribute] ?? null);
            } else {
                $value = ($data[$field->attribute] ?? null) === null || ! $field->isExportable() ? null : $field->exportValue($item);
            }

            // A price exports as a number, so spreadsheets can add it up. People read its decimals.
            $resolved = is_float($value) ? $field->resolve($item) : null;
            $value = is_string($resolved) ? $resolved : $value;

            if ($value !== null && $value !== '') {
                $described[] = ['label' => $field->label, 'value' => is_bool($value) ? (string) __($value ? 'admin::ui.yes' : 'admin::ui.no') : (string) $value];
            }
        }

        return $described;
    }

    /**
     * Load the records a value names, as models, keys or a list of either, in that order.
     *
     * Only records the field offers are found, so a value outside its scope is dropped.
     *
     * @return Collection<int, Model>
     */
    private function chosenRecords(BelongsTo|BelongsToMany $field, mixed $value): Collection
    {
        $items = match (true) {
            $value instanceof Enumerable => $value->all(),
            is_array($value) => $value,
            default => [$value],
        };

        $keys = [];

        foreach ($items as $item) {
            $key = $item instanceof Model ? $item->getKey() : $item;

            if (is_int($key) || is_string($key)) {
                $keys[(string) $key] = $key;
            }
        }

        if ($keys === []) {
            return new Collection;
        }

        $found = $field->optionsQuery()->whereKey(array_values($keys))->get()->keyBy(fn (Model $model): string => (string) $model->getKey());

        return new Collection(array_values(array_filter(array_map(fn (string $key): ?Model => $found->get($key), array_keys($keys)))));
    }

    /**
     * The titles of the chosen records, joined by commas.
     */
    private function describeChoice(BelongsTo|BelongsToMany $field, mixed $value): ?string
    {
        $records = match (true) {
            $value instanceof Model => [$value],
            $value instanceof Enumerable => $value->all(),
            default => [],
        };

        $titles = array_map(fn (Model $model): string => (string) $field->relatedResource()->title($model), array_filter($records, fn (mixed $record): bool => $record instanceof Model));

        return $titles === [] ? null : implode(', ', $titles);
    }

    /**
     * Whether the field chooses records of its related resource rather than holding a value of its own.
     *
     * @phpstan-assert-if-true BelongsTo|BelongsToMany $field
     */
    private static function choosesRecords(Field $field): bool
    {
        return $field instanceof BelongsTo || $field instanceof BelongsToMany;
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

            if ($field instanceof BelongsToMany && $field->hasPivotFields()) {
                throw new LogicException("Field {$name} cannot have pivotFields().");
            }

            if (! $field->worksWithoutRecord() && ! self::choosesRecords($field)) {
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
