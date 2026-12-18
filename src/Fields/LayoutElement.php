<?php

namespace WebtopUs\Admin\Fields;

use InvalidArgumentException;
use WebtopUs\Admin\Fields\Concerns\HasCondition;

/**
 * Something on the form that holds or separates fields and stores nothing, such as a section.
 *
 * Fields inside behave exactly as they would outside, and Resource::flatFields()
 * lists them in place.
 */
abstract class LayoutElement
{
    use HasCondition;

    /**
     * Get the fields and elements inside, in order.
     *
     * @return list<Field|LayoutElement>
     */
    public function items(): array
    {
        return [];
    }

    /**
     * Get the definition sent to the frontend, without the items inside.
     *
     * @return array<string, mixed>
     */
    abstract public function toDefinition(): array;

    /**
     * Refuse items an element cannot hold.
     *
     * @param  array<int, mixed>  $items
     * @param  list<class-string>  $allowed
     * @return list<Field|LayoutElement>
     *
     * @throws InvalidArgumentException When the list is empty or holds anything else.
     */
    protected static function checkedItems(array $items, array $allowed, string $name): array
    {
        if ($items === []) {
            throw new InvalidArgumentException("{$name} needs at least one item.");
        }

        $checked = [];

        foreach ($items as $item) {
            if (! ($item instanceof Field || $item instanceof LayoutElement) || ! array_any($allowed, fn (string $class): bool => $item instanceof $class)) {
                throw new InvalidArgumentException("{$name} cannot hold a ".(is_object($item) ? class_basename($item) : get_debug_type($item)).'.');
            }

            $checked[] = $item;
        }

        return $checked;
    }
}
