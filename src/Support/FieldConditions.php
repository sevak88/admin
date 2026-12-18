<?php

namespace WebtopUs\Admin\Support;

use Closure;
use LogicException;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\LayoutElement;

/**
 * Tests the conditions of `showWhen()` and `hideWhen()` across a resource's fields.
 *
 * A field hidden by its own condition reads as empty in the conditions of
 * others, so a chain never depends on a value nobody can see.
 * `resources/js/lib/conditions.ts` follows the same steps on the form.
 */
final class FieldConditions
{
    /**
     * Refuse conditions that the form could not test, or that would read values people cannot see.
     *
     * @param  array<int, Field>  $fields  Every field of the resource, as `flatFields()` lists them.
     *
     * @throws LogicException When a condition names a missing, unsuitable or circular field.
     */
    public static function check(array $fields, string $owner): void
    {
        $byAttribute = self::keyed($fields);

        foreach ($fields as $field) {
            $condition = $field->visibilityCondition();

            if ($condition === null) {
                continue;
            }

            foreach ($condition->attributes() as $attribute) {
                $name = "{$owner} shows [{$field->attribute}] depending on [{$attribute}]";
                $source = $byAttribute[$attribute] ?? null;

                if ($source === null || $source === $field) {
                    throw new LogicException("{$name}, but no other field in fields() has that attribute.");
                }

                if (! $source->isAuditable() || $source->masksAuditValue()) {
                    throw new LogicException("{$name}, which has no value a condition can read.");
                }

                if ($source->isInlineEditable()) {
                    throw new LogicException("{$name}, so [{$attribute}] cannot be edited inline, which would skip the form's conditions.");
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
     * Refuse conditions of headings, notes and other layout that the form could not test.
     *
     * Fields inside an element carry its condition, so check() covers those too.
     *
     * @param  list<LayoutElement>  $elements
     * @param  array<int, Field>  $fields  Every field of the resource, as `flatFields()` lists them.
     *
     * @throws LogicException When a condition names a missing or unsuitable field.
     */
    public static function checkElements(array $elements, array $fields, string $owner): void
    {
        $byAttribute = self::keyed($fields);

        foreach ($elements as $element) {
            foreach ($element->visibilityCondition()?->attributes() ?? [] as $attribute) {
                $source = $byAttribute[$attribute] ?? null;
                $name = "{$owner} shows a ".mb_strtolower(class_basename($element))." depending on [{$attribute}]";

                if ($source === null) {
                    throw new LogicException("{$name}, but no field in fields() has that attribute.");
                }

                if (! $source->isAuditable() || $source->masksAuditValue()) {
                    throw new LogicException("{$name}, which has no value a condition can read.");
                }
            }
        }
    }

    /**
     * Get the attributes of the fields whose conditions fail.
     *
     * @param  array<int, Field>  $fields  Every field of the resource, as `flatFields()` lists them.
     * @param  Closure(Field): mixed  $valueOf  Gets a field's value, as the form holds it.
     * @return list<string>
     */
    public static function hiddenAttributes(array $fields, Closure $valueOf): array
    {
        $byAttribute = self::keyed($fields);

        if (! array_any($fields, fn (Field $field): bool => $field->visibilityCondition() !== null)) {
            return [];
        }

        /** @var array<string, bool> $shown */
        $shown = [];

        $isShown = function (Field $field) use (&$isShown, &$shown, $byAttribute, $valueOf): bool {
            if (array_key_exists($field->attribute, $shown)) {
                return $shown[$field->attribute];
            }

            $condition = $field->visibilityCondition();

            if ($condition === null) {
                return $shown[$field->attribute] = true;
            }

            return $shown[$field->attribute] = $condition->passes(function (string $attribute) use ($isShown, $byAttribute, $valueOf): mixed {
                $source = $byAttribute[$attribute] ?? null;

                return $source !== null && $isShown($source) ? self::comparedValue($source, $valueOf) : null;
            });
        };

        return array_values(array_map(
            fn (Field $field): string => $field->attribute,
            array_filter($fields, fn (Field $field): bool => ! $isShown($field)),
        ));
    }

    /**
     * A translatable field is compared by its main language.
     *
     * @param  Closure(Field): mixed  $valueOf
     */
    private static function comparedValue(Field $field, Closure $valueOf): mixed
    {
        $value = $valueOf($field);

        if ($field->isTranslatable()) {
            return is_array($value) ? ($value[ContentLocales::main()] ?? null) : null;
        }

        return $value;
    }

    /**
     * @param  array<string, Field>  $byAttribute
     * @param  list<string>  $path
     */
    private static function refuseCycle(Field $field, array $byAttribute, array $path, string $owner): void
    {
        if (in_array($field->attribute, $path, true)) {
            throw new LogicException("{$owner} has fields whose conditions depend on each other: ".implode(' → ', [...$path, $field->attribute]).'.');
        }

        foreach ($field->visibilityCondition()?->attributes() ?? [] as $attribute) {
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
