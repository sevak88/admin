<?php

namespace Sevak88\Admin\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use Sevak88\Admin\Resource as AdminResource;
use Sevak88\Admin\Support\ContentLocales;

/**
 * A list of items stored as JSON in one column, where each item holds the same sub-fields.
 *
 * Each item is read and written through an in-memory RepeaterItem, so every
 * sub-field keeps its own resolve(), fill() and rules. The column must be
 * JSON, or the model needs an array cast.
 */
class Repeater extends Field
{
    /** @var list<Field> */
    private array $subFields = [];

    private ?string $itemLabelAttribute = null;

    private int $minItems = 0;

    private ?int $maxItems = null;

    private bool $isCollapsed = false;

    public function component(): string
    {
        return 'repeater';
    }

    /**
     * Set the sub-fields every item holds.
     *
     * Sub-fields cannot be translatable, read-only or hidden on a form, and
     * relationship, file, slug, password and repeater fields cannot be used.
     * Translate the whole repeater instead.
     *
     * @param  list<Field>  $subFields
     *
     * @throws LogicException When a sub-field cannot be stored inside an item.
     */
    public function fields(array $subFields): static
    {
        if ($subFields === []) {
            throw new InvalidArgumentException("The [{$this->attribute}] repeater needs at least one sub-field.");
        }

        $attributes = [];

        foreach ($subFields as $subField) {
            $name = "[{$subField->attribute}] in the [{$this->attribute}] repeater";

            if (! $subField->supportsRepeating()) {
                throw new LogicException($subField::class." fields cannot be used in a repeater, so {$name} is not allowed.");
            }

            if ($subField->visibilityCondition() !== null) {
                throw new LogicException("Sub-field {$name} cannot have a showWhen() or hideWhen() condition.");
            }

            if ($subField->dependencies() !== []) {
                throw new LogicException("Sub-field {$name} cannot use dependsOn().");
            }

            if ($subField->isTranslatable()) {
                throw new LogicException("Sub-field {$name} cannot be translatable. Make the repeater translatable instead.");
            }

            if (! $subField->isWritableOn(FieldContext::Create) || ! $subField->isWritableOn(FieldContext::Update)) {
                throw new LogicException("Sub-field {$name} cannot be read-only or hidden on a form.");
            }

            if (in_array($subField->attribute, $attributes, true)) {
                throw new LogicException("Sub-field {$name} is listed more than once.");
            }

            $attributes[] = $subField->attribute;
        }

        $this->subFields = $subFields;

        return $this;
    }

    /**
     * Use a sub-field's value as each item's heading, in place of its number.
     */
    public function itemLabel(string $attribute): static
    {
        $this->itemLabelAttribute = $attribute;

        return $this;
    }

    /**
     * Start the form with every stored item collapsed, showing only its heading.
     *
     * New items, and items with errors after a failed save, open anyway.
     */
    public function collapsed(bool $isCollapsed = true): static
    {
        $this->isCollapsed = $isCollapsed;

        return $this;
    }

    /**
     * Require at least this many items. One or more makes the field required.
     */
    public function minItems(int $minItems): static
    {
        if ($minItems < 0 || ($this->maxItems !== null && $minItems > $this->maxItems)) {
            throw new InvalidArgumentException("The minimum number of items must be between 0 and the maximum, [{$minItems}] given.");
        }

        $this->minItems = $minItems;

        return $this;
    }

    /**
     * Allow at most this many items. The form hides its Add button at the limit.
     */
    public function maxItems(int $maxItems): static
    {
        if ($maxItems < 1 || $maxItems < $this->minItems) {
            throw new InvalidArgumentException("The maximum number of items must be at least 1 and the minimum, [{$maxItems}] given.");
        }

        $this->maxItems = $maxItems;

        return $this;
    }

    /**
     * @return list<Field>
     *
     * @throws LogicException When no sub-fields were set.
     */
    public function subFields(): array
    {
        if ($this->subFields === []) {
            throw new LogicException("The [{$this->attribute}] repeater needs sub-fields. Call fields() on it.");
        }

        return $this->subFields;
    }

    public function forResource(AdminResource $resource): static
    {
        foreach ($this->subFields() as $subField) {
            $subField->forResource($resource);
        }

        return $this;
    }

    /**
     * A list of items in a JSON column cannot be ordered or matched.
     */
    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    /**
     * Get the items, with only declared sub-fields, each read by its own field.
     *
     * A translatable repeater returns a list per content locale, with null for empty ones.
     */
    public function resolve(Model $record): mixed
    {
        $value = parent::resolve($record);

        if (! $this->isTranslatable) {
            return $this->resolveItems($value);
        }

        $lists = [];

        foreach (is_array($value) ? $value : [] as $locale => $list) {
            $items = $this->resolveItems($list);
            $lists[$locale] = $items === [] ? null : $items;
        }

        return $lists;
    }

    /**
     * Write each item through its sub-fields, keeping only declared attributes.
     *
     * An empty list is stored as []. A translatable repeater removes empty
     * languages, so they fall back to the main one.
     */
    public function fill(Model $record, mixed $value): void
    {
        if ($this->isTranslatable) {
            $lists = [];

            foreach (is_array($value) ? $value : [] as $locale => $list) {
                $items = $this->fillItems($list);
                $lists[$locale] = $items === [] ? null : $items;
            }

            $this->fillTranslations($record, $lists);

            return;
        }

        $items = $this->fillItems($value);

        $record->setAttribute(
            $this->attribute,
            $record->hasCast($this->attribute) ? $items : json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * A minimum of one or more items makes the list itself required.
     */
    public function rulesFor(FieldContext $context, ?Model $record = null): array
    {
        $rules = parent::rulesFor($context, $record);

        if ($this->minItems === 0 || in_array('required', $rules, true)) {
            return $rules;
        }

        return ['required', ...array_values(array_filter($rules, fn (mixed $rule): bool => $rule !== 'nullable'))];
    }

    /**
     * Add the rules of each item and sub-field, keyed such as `faq.*.question`.
     *
     * Items only accept declared sub-fields. Sub-field rule closures receive
     * the record being edited, or null when creating.
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        $rules = parent::validationRules($context, $record);
        $itemRules = ['' => ['required', 'array:'.implode(',', $this->subAttributes())]];

        foreach ($this->subFields() as $subField) {
            foreach ($subField->validationRules($context, $record) as $key => $subFieldRules) {
                $itemRules[".{$key}"] = $subFieldRules;
            }
        }

        foreach (array_keys($this->listLabels()) as $path) {
            foreach ($itemRules as $key => $keyRules) {
                $rules["{$path}.*{$key}"] = $keyRules;
            }
        }

        return $rules;
    }

    /**
     * Name item errors by position, such as `FAQ #2 Question`.
     */
    public function validationAttributes(): array
    {
        $attributes = parent::validationAttributes();

        foreach ($this->listLabels() as $path => $listLabel) {
            $attributes["{$path}.*"] = __('admin::ui.repeater_item_attribute', ['field' => $listLabel]);

            foreach ($this->subFields() as $subField) {
                foreach ($subField->validationAttributes() as $key => $subFieldLabel) {
                    $attributes["{$path}.*.{$key}"] = __('admin::ui.repeater_sub_field_attribute', [
                        'field' => $listLabel,
                        'sub_field' => $subFieldLabel,
                    ]);
                }
            }
        }

        return $attributes;
    }

    /**
     * Sub-field definitions are sent in order, so the form can render each item.
     *
     * @throws LogicException When the item label is not a sub-field.
     */
    public function meta(): array
    {
        if ($this->itemLabelAttribute !== null && ! in_array($this->itemLabelAttribute, $this->subAttributes(), true)) {
            throw new LogicException("The [{$this->attribute}] repeater has no [{$this->itemLabelAttribute}] sub-field to label items with.");
        }

        return [
            'fields' => array_map(fn (Field $subField): array => $subField->toDefinition(), $this->subFields()),
            'item_label' => $this->itemLabelAttribute,
            'min_items' => $this->minItems,
            'max_items' => $this->maxItems,
            'collapsed' => $this->isCollapsed,
            'owns_item_errors' => true,
        ];
    }

    protected function typeRules(): array
    {
        return [
            'array',
            'list',
            ...($this->minItems > 0 ? ["min:{$this->minItems}"] : []),
            ...($this->maxItems === null ? [] : ["max:{$this->maxItems}"]),
        ];
    }

    /**
     * Repeaters cannot be nested, because item errors and inputs are keyed one level deep.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    /**
     * A list of items does not fit in a cell.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolveItems(mixed $stored): array
    {
        $items = [];

        foreach ($this->storedList($stored) as $storedItem) {
            if (! is_array($storedItem)) {
                continue;
            }

            $item = RepeaterItem::withAttributes($this->subAttributes());

            foreach ($this->subFields() as $subField) {
                $item->setAttribute($subField->attribute, $storedItem[$subField->attribute] ?? null);
            }

            $values = [];

            foreach ($this->subFields() as $subField) {
                $values[$subField->attribute] = $subField->resolve($item);
            }

            $items[] = $values;
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fillItems(mixed $submitted): array
    {
        $items = [];

        foreach (is_array($submitted) ? array_values($submitted) : [] as $submittedItem) {
            if (! is_array($submittedItem)) {
                continue;
            }

            $item = RepeaterItem::withAttributes($this->subAttributes());

            foreach ($this->subFields() as $subField) {
                $subField->fill($item, $submittedItem[$subField->attribute] ?? null);
            }

            $items[] = $item->values();
        }

        return $items;
    }

    /**
     * Get each list's input path and name: one list, or one per content locale.
     *
     * @return array<string, string>
     */
    private function listLabels(): array
    {
        if (! $this->isTranslatable) {
            return [$this->attribute => $this->label];
        }

        $labels = [];

        foreach (ContentLocales::all() as $locale => $name) {
            $labels["{$this->attribute}.{$locale}"] = "{$this->label} ({$name})";
        }

        return $labels;
    }

    /**
     * @return list<string>
     */
    private function subAttributes(): array
    {
        return array_map(fn (Field $subField): string => $subField->attribute, $this->subFields());
    }
}
