<?php

namespace WebtopUs\Admin\Support;

use Closure;
use LogicException;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;

/**
 * Runs the `dependsOn()` callbacks of a resource's fields with the values of the fields they read.
 */
final class FieldDependencies
{
    /**
     * Refuse dependencies the form could not send, or that an inline edit would skip.
     *
     * @param  array<int, Field>  $fields  Every field of the resource, as `flatFields()` lists them.
     *
     * @throws LogicException When a dependency names a missing, unsuitable or circular field.
     */
    public static function check(array $fields, string $owner): void
    {
        $byAttribute = self::keyed($fields);

        foreach ($fields as $field) {
            if ($field->dependencies() === []) {
                continue;
            }

            if ($field->isInlineEditable()) {
                throw new LogicException("{$owner} changes [{$field->attribute}] with dependsOn(), so it cannot be edited inline, which would skip the other fields' values.");
            }

            foreach ($field->dependencies() as $attribute) {
                $name = "{$owner} changes [{$field->attribute}] depending on [{$attribute}]";
                $source = $byAttribute[$attribute] ?? null;

                if ($source === null || $source === $field) {
                    throw new LogicException("{$name}, but no other field in fields() has that attribute.");
                }

                if (! $source->isAuditable() || $source->masksAuditValue()) {
                    throw new LogicException("{$name}, which has no value it can read.");
                }

                if ($source->isInlineEditable()) {
                    throw new LogicException("{$name}, so [{$attribute}] cannot be edited inline, which would skip the change.");
                }

                foreach ([FieldContext::Create, FieldContext::Update] as $context) {
                    if ($field->isVisibleOn($context) && ! $source->isVisibleOn($context)) {
                        throw new LogicException("{$name}, so [{$attribute}] must be on every form [{$field->attribute}] is on.");
                    }
                }
            }
        }

        foreach ($fields as $field) {
            self::refuseCycle($field, $byAttribute, [], $owner);
        }
    }

    /**
     * Run every field's callbacks, changing the given field objects in place.
     *
     * @param  array<int, Field>  $fields  The fields to change.
     * @param  array<int, Field>  $sources  Every field of the resource, which the values are read from.
     * @param  Closure(Field): mixed  $valueOf  Gets a field's value, as the form holds it.
     */
    public static function apply(array $fields, array $sources, Closure $valueOf): void
    {
        $byAttribute = self::keyed($sources);

        foreach ($fields as $field) {
            if ($field->dependencies() !== []) {
                $field->applyDependencies(self::valuesFor($field, $byAttribute, $valueOf));
            }
        }
    }

    /**
     * Get the values a field's callbacks receive, keyed by attribute. A translatable field gives its main language.
     *
     * @param  array<string, Field>  $byAttribute
     * @param  Closure(Field): mixed  $valueOf
     * @return array<string, mixed>
     */
    private static function valuesFor(Field $field, array $byAttribute, Closure $valueOf): array
    {
        $values = [];

        foreach ($field->dependencies() as $attribute) {
            $source = $byAttribute[$attribute] ?? null;
            $value = $source === null ? null : $valueOf($source);

            $values[$attribute] = $source?->isTranslatable()
                ? (is_array($value) ? ($value[ContentLocales::main()] ?? null) : null)
                : $value;
        }

        return $values;
    }

    /**
     * @param  array<string, Field>  $byAttribute
     * @param  list<string>  $path
     */
    private static function refuseCycle(Field $field, array $byAttribute, array $path, string $owner): void
    {
        if (in_array($field->attribute, $path, true)) {
            throw new LogicException("{$owner} has fields that depend on each other with dependsOn(): ".implode(' → ', [...$path, $field->attribute]).'.');
        }

        foreach ($field->dependencies() as $attribute) {
            if (isset($byAttribute[$attribute])) {
                self::refuseCycle($byAttribute[$attribute], $byAttribute, [...$path, $field->attribute], $owner);
            }
        }
    }

    /**
     * @param  array<int, Field>  $fields
     * @return array<string, Field>
     */
    private static function keyed(array $fields): array
    {
        $byAttribute = [];

        foreach ($fields as $field) {
            $byAttribute[$field->attribute] = $field;
        }

        return $byAttribute;
    }
}
