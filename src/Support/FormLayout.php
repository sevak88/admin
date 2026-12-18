<?php

namespace WebtopUs\Admin\Support;

use Closure;
use Illuminate\Support\Str;
use WebtopUs\Admin\Fields\Condition;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\LayoutElement;
use WebtopUs\Admin\Fields\Section;
use WebtopUs\Admin\Fields\Tab;

/**
 * Walks the tabs, sections and other layout of a resource's fields().
 *
 * @internal
 */
final class FormLayout
{
    /**
     * Visit every field in order, with its tab key and the condition of the elements around it.
     *
     * @param  array<int, Field|Tab|LayoutElement>  $items
     * @param  Closure(Field, string|null, Condition|null): void  $visit
     */
    public static function eachField(array $items, Closure $visit): void
    {
        self::walk($items, null, null, $visit, fn (LayoutElement $element): null => null);
    }

    /**
     * Get every element that is not a field or a tab.
     *
     * @param  array<int, Field|Tab|LayoutElement>  $items
     * @return list<LayoutElement>
     */
    public static function elements(array $items): array
    {
        $elements = [];

        self::walk($items, null, null, fn (Field $field): null => null, function (LayoutElement $element) use (&$elements): void {
            $elements[] = $element;
        });

        return $elements;
    }

    /**
     * Describe the layout for the frontend: a tree of nodes that name fields by attribute, each top node with its tab key.
     *
     * @param  array<int, Field|Tab|LayoutElement>  $items
     * @return list<array<string, mixed>>
     */
    public static function nodes(array $items): array
    {
        $nodes = [];
        $sectionKeys = [];

        foreach ($items as $item) {
            foreach ($item instanceof Tab ? $item->items() : [$item] as $inner) {
                $nodes[] = [...self::node($inner, $sectionKeys), 'tab' => $item instanceof Tab ? $item->keyName() : null];
            }
        }

        return $nodes;
    }

    /**
     * @param  array<string, int>  $sectionKeys  How often each section key was used, so two sections with one title get their own.
     * @return array<string, mixed>
     */
    private static function node(Field|LayoutElement $item, array &$sectionKeys): array
    {
        if ($item instanceof Field) {
            return ['type' => 'field', 'attribute' => $item->attribute];
        }

        $node = [...$item->toDefinition(), 'show_when' => $item->visibilityCondition()?->toDefinition()];

        if ($item instanceof Section) {
            $key = Str::slug($item->label) ?: 'section';
            $sectionKeys[$key] = ($sectionKeys[$key] ?? 0) + 1;
            $node['key'] = $sectionKeys[$key] === 1 ? $key : "{$key}-{$sectionKeys[$key]}";
        }

        if ($item->items() !== []) {
            $node['items'] = [];

            foreach ($item->items() as $inner) {
                $node['items'][] = self::node($inner, $sectionKeys);
            }
        }

        return $node;
    }

    /**
     * @param  array<int, Field|Tab|LayoutElement>  $items
     * @param  Closure(Field, string|null, Condition|null): mixed  $visitField
     * @param  Closure(LayoutElement): mixed  $visitElement
     */
    private static function walk(array $items, ?string $tabKey, ?Condition $outer, Closure $visitField, Closure $visitElement): void
    {
        foreach ($items as $item) {
            if ($item instanceof Tab) {
                self::walk($item->items(), $item->keyName(), $outer, $visitField, $visitElement);
            } elseif ($item instanceof Field) {
                $visitField($item, $tabKey, $outer);
            } else {
                $visitElement($item);

                $own = $item->visibilityCondition();

                self::walk($item->items(), $tabKey, $outer !== null && $own !== null ? Condition::all($outer, $own) : ($own ?? $outer), $visitField, $visitElement);
            }
        }
    }
}
