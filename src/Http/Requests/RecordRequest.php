<?php

namespace Sevak88\Admin\Http\Requests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Sevak88\Admin\Fields\Field;
use Sevak88\Admin\Fields\FieldContext;
use Sevak88\Admin\Resource;
use Sevak88\Admin\Resource as AdminResource;

abstract class RecordRequest extends FormRequest
{
    /** @var list<string>|null */
    private ?array $hiddenAttributes = null;

    /** @var array<int, Field>|null */
    private ?array $writableFields = null;

    /**
     * Get the context this request writes in.
     */
    abstract protected function context(): FieldContext;

    /**
     * Only writable fields get rules, so any other submitted key is dropped.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [];

        foreach ($this->writableFields() as $field) {
            $rules = [...$rules, ...$field->validationRules($this->context(), $this->adminRecord())];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach ($this->writableFields() as $field) {
            $attributes = [...$attributes, ...$field->validationAttributes()];
        }

        return $attributes;
    }

    /**
     * Write the validated values to the record.
     */
    public function fillRecord(Model $record): void
    {
        $validated = $this->validated();

        foreach ($this->writableFields() as $field) {
            if (array_key_exists($field->attribute, $validated)) {
                $field->fill($record, $validated[$field->attribute]);
            }
        }

        foreach ($this->clearedFields() as $field) {
            $field->clear($record);
        }
    }

    /**
     * Write the validated values, save the record, then let each field finish its work.
     */
    public function saveRecord(Model $record): void
    {
        $this->fillRecord($record);

        $this->adminResource()->reorder()?->placeNewRecord($this->adminResource()->query(), $record);

        $record->save();

        foreach ([...$this->writableFields(), ...$this->clearedFields()] as $field) {
            $field->afterSave($record);
        }
    }

    public function adminResource(): Resource
    {
        /** @var AdminResource */
        return $this->route('adminResource');
    }

    public function adminRecord(): ?Model
    {
        /** @var Model|null */
        return $this->route('adminRecord');
    }

    /**
     * The fields this form may write. A field hidden by its condition is left out, so it is neither validated nor written.
     *
     * @return array<int, Field>
     */
    private function writableFields(): array
    {
        return $this->writableFields ??= $this->prepareWritableFields();
    }

    /**
     * Build the fields once, so the changes their `dependsOn()` callbacks make hold for rules, writing and afterSave().
     *
     * @return array<int, Field>
     */
    private function prepareWritableFields(): array
    {
        $hidden = $this->hiddenAttributes();

        $fields = array_values(array_filter(
            $this->adminResource()->writableFieldsFor($this->context()),
            fn (Field $field): bool => ! in_array($field->attribute, $hidden, true),
        ));

        $this->adminResource()->applyDependencies($fields, $this->context(), $this->all(), $this->adminRecord());

        return $fields;
    }

    /**
     * The writable fields hidden by their condition that ask to be emptied with `clearWhenHidden()`.
     *
     * @return array<int, Field>
     */
    private function clearedFields(): array
    {
        $hidden = $this->hiddenAttributes();

        return array_values(array_filter(
            $this->adminResource()->writableFieldsFor($this->context()),
            fn (Field $field): bool => $field->isClearedWhenHidden() && in_array($field->attribute, $hidden, true),
        ));
    }

    /**
     * @return list<string>
     */
    private function hiddenAttributes(): array
    {
        return $this->hiddenAttributes ??= $this->adminResource()->hiddenAttributesForInput($this->context(), $this->all(), $this->adminRecord());
    }
}
