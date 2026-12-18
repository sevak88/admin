<?php

namespace WebtopUs\Admin\Fields\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany as BelongsToManyRelation;
use Illuminate\Database\Eloquent\Relations\MorphToMany as MorphToManyRelation;
use Illuminate\Database\Eloquent\Relations\Pivot;
use LogicException;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;

/**
 * Edits columns of the pivot row with each record of a BelongsToMany, such as a quantity.
 *
 * Each field reads and writes a pivot model, so casts of a custom pivot class apply.
 */
trait HasPivotFields
{
    use HoldsSubFields;

    /** @var list<Field> */
    private array $pivotFields = [];

    /**
     * Edit these columns of the pivot row with each chosen record.
     *
     * The value is then a list of {id, pivot} rows instead of keys. Other pivot
     * columns keep their values. Fields that a Repeater refuses are refused here too.
     *
     * @param  list<Field>  $pivotFields
     *
     * @throws LogicException When a field cannot be stored on a pivot row.
     */
    public function pivotFields(array $pivotFields): static
    {
        $this->pivotFields = $this->checkedSubFields($pivotFields, 'pivot');

        return $this;
    }

    public function hasPivotFields(): bool
    {
        return $this->pivotFields !== [];
    }

    /**
     * @return list<string>
     */
    private function pivotAttributes(): array
    {
        return array_map(fn (Field $field): string => $field->attribute, $this->pivotFields);
    }

    /**
     * Refuse a pivot field on one of the keys, which would point the row at another record.
     *
     * @param  BelongsToManyRelation<Model, Model>  $relation
     *
     * @throws LogicException When a field's attribute is a key of the pivot table.
     */
    private function refusePivotKeys(BelongsToManyRelation $relation): void
    {
        $keys = [
            $relation->getForeignPivotKeyName(),
            $relation->getRelatedPivotKeyName(),
            ...($relation instanceof MorphToManyRelation ? [$relation->getMorphType()] : []),
        ];

        foreach (array_intersect($this->pivotAttributes(), $keys) as $attribute) {
            throw new LogicException("The [{$this->attribute}] field cannot edit [{$attribute}], which is a key of its pivot table.");
        }
    }

    /**
     * Whether an eager loaded relationship read every pivot column, so a value is never shown, or saved, as empty by mistake.
     *
     * @param  iterable<Model>  $relatedModels
     */
    private function pivotIsLoaded(iterable $relatedModels, string $accessor): bool
    {
        foreach ($relatedModels as $model) {
            $pivot = $model->relationLoaded($accessor) ? $model->getRelation($accessor) : null;

            return $pivot instanceof Model && array_diff($this->pivotAttributes(), array_keys($pivot->getAttributes())) === [];
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolvePivot(Model $pivot): array
    {
        $values = [];

        foreach ($this->pivotFields as $field) {
            $values[$field->attribute] = $field->resolve($pivot);
        }

        return $values;
    }

    /**
     * Write submitted pivot values through their fields, and get them as sync() expects.
     *
     * A custom pivot class casts what it gets, so it gets cast values. A plain pivot gets what is stored.
     *
     * @param  BelongsToManyRelation<Model, Model>  $relation
     * @param  array<array-key, mixed>  $submitted
     * @return array<string, mixed>
     */
    private function pivotValues(BelongsToManyRelation $relation, array $submitted): array
    {
        $pivot = $relation->newPivot();
        $usesCustomClass = $relation->getPivotClass() !== Pivot::class;

        foreach ($this->pivotFields as $field) {
            $field->fill($pivot, $submitted[$field->attribute] ?? null);
        }

        $stored = $pivot->getAttributes();
        $values = [];

        foreach (array_intersect($this->pivotAttributes(), array_keys($stored)) as $attribute) {
            $values[$attribute] = $usesCustomClass ? $pivot->getAttribute($attribute) : $stored[$attribute];
        }

        return $values;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function pivotRules(FieldContext $context, ?Model $record): array
    {
        $rules = [
            "{$this->attribute}.*" => ['required', 'array:id,pivot'],
            "{$this->attribute}.*.id" => ['required', 'distinct:strict'],
            "{$this->attribute}.*.pivot" => ['nullable', 'array:'.implode(',', $this->pivotAttributes())],
        ];

        foreach ($this->pivotFields as $field) {
            foreach ($field->validationRules($context, $record) as $key => $fieldRules) {
                $rules["{$this->attribute}.*.pivot.{$key}"] = $fieldRules;
            }
        }

        return $rules;
    }

    /**
     * Name errors by position, such as `Products #2 Quantity`.
     *
     * @return array<string, string>
     */
    private function pivotValidationAttributes(): array
    {
        $itemName = __('admin::ui.repeater_item_attribute', ['field' => $this->label]);
        $attributes = array_fill_keys(["{$this->attribute}.*", "{$this->attribute}.*.id", "{$this->attribute}.*.pivot"], $itemName);

        foreach ($this->pivotFields as $field) {
            foreach ($field->validationAttributes() as $key => $label) {
                $attributes["{$this->attribute}.*.pivot.{$key}"] = __('admin::ui.repeater_sub_field_attribute', ['field' => $this->label, 'sub_field' => $label]);
            }
        }

        return $attributes;
    }

    /**
     * Describe a pivot row in an export, such as `Quantity: 2, Role: Lead`.
     */
    private function exportPivot(Model $pivot): string
    {
        $parts = [];

        foreach ($this->pivotFields as $field) {
            $value = $field->isExportable() ? $field->exportValue($pivot) : null;

            if (is_bool($value)) {
                $value = (string) __($value ? 'admin::ui.yes' : 'admin::ui.no');
            }

            if ($value !== null && $value !== '') {
                $parts[] = "{$field->label}: {$value}";
            }
        }

        return implode(', ', $parts);
    }
}
