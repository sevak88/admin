<?php

namespace WebtopUs\Admin\Fields\Concerns;

use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;

/**
 * Checks the fields another field holds, such as a repeater's items and a pivot table's columns.
 */
trait HoldsSubFields
{
    /**
     * Refuse sub-fields that need a real record, their own route, or the form's other fields.
     *
     * @param  list<Field>  $subFields
     * @param  string  $holder  What holds them, such as `repeater`, for the message.
     * @return list<Field>
     *
     * @throws LogicException When a sub-field cannot be held.
     */
    private function checkedSubFields(array $subFields, string $holder): array
    {
        if ($subFields === []) {
            throw new InvalidArgumentException("The [{$this->attribute}] {$holder} needs at least one sub-field.");
        }

        $attributes = [];

        foreach ($subFields as $subField) {
            $name = "[{$subField->attribute}] in the [{$this->attribute}] {$holder}";

            if (! $subField->supportsRepeating()) {
                throw new LogicException($subField::class." fields cannot be used in a {$holder}, so {$name} is not allowed.");
            }

            if ($subField->visibilityCondition() !== null) {
                throw new LogicException("Sub-field {$name} cannot have a showWhen() or hideWhen() condition.");
            }

            if ($subField->dependencies() !== []) {
                throw new LogicException("Sub-field {$name} cannot use dependsOn().");
            }

            if ($subField->isTranslatable()) {
                throw new LogicException("Sub-field {$name} cannot be translatable.".($holder === 'repeater' ? ' Make the repeater translatable instead.' : ''));
            }

            if (! $subField->isWritableOn(FieldContext::Create) || ! $subField->isWritableOn(FieldContext::Update)) {
                throw new LogicException("Sub-field {$name} cannot be read-only or hidden on a form.");
            }

            if (in_array($subField->attribute, $attributes, true)) {
                throw new LogicException("Sub-field {$name} is listed more than once.");
            }

            $attributes[] = $subField->attribute;
        }

        return $subFields;
    }
}
