<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Support\Str;
use InvalidArgumentException;
use WebtopUs\Admin\Support\FormLayout;

/**
 * Groups fields under a tab on the form, and a heading on the detail page.
 *
 * A tab is layout only. Its fields behave exactly as they would outside it,
 * and Resource::flatFields() lists them in place.
 *
 * @phpstan-consistent-constructor
 */
class Tab
{
    private string $key;

    /** @var list<Field|LayoutElement> */
    private readonly array $items;

    /**
     * @param  array<int, Field|LayoutElement|Tab>  $items
     *
     * @throws InvalidArgumentException When the list holds another tab.
     */
    public function __construct(public readonly string $label, array $items)
    {
        $this->items = array_values(array_map(function (Field|LayoutElement|Tab $item) use ($label): Field|LayoutElement {
            if ($item instanceof Tab) {
                throw new InvalidArgumentException("The [{$label}] tab can only hold fields, sections, columns, headings and notes. Tabs cannot be nested.");
            }

            return $item;
        }, $items));

        $this->key = Str::slug($label) ?: 'tab';
    }

    /**
     * Create a new tab.
     *
     * @param  array<int, Field|LayoutElement|Tab>  $items
     */
    public static function make(string $label, array $items): static
    {
        return new static($label, $items);
    }

    /**
     * Set the key used in the API and the page address. The label in slug form is used otherwise.
     */
    public function key(string $key): static
    {
        $this->key = $key;

        return $this;
    }

    public function keyName(): string
    {
        return $this->key;
    }

    /**
     * Get the fields and layout elements inside, in order.
     *
     * @return list<Field|LayoutElement>
     */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * Get every field inside, including those in sections and columns.
     *
     * @return array<int, Field>
     */
    public function fields(): array
    {
        $fields = [];

        FormLayout::eachField($this->items, function (Field $field) use (&$fields): void {
            $fields[] = $field;
        });

        return $fields;
    }

    /**
     * @return array{key: string, label: string}
     */
    public function toDefinition(): array
    {
        return ['key' => $this->key, 'label' => $this->label];
    }
}
