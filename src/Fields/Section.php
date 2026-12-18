<?php

namespace WebtopUs\Admin\Fields;

use InvalidArgumentException;

/**
 * A titled group of fields on the form, and a headed group on the detail page.
 *
 * @phpstan-consistent-constructor
 */
class Section extends LayoutElement
{
    /** @var list<Field|LayoutElement> */
    private readonly array $items;

    private ?string $description = null;

    private bool $isCollapsible = false;

    private bool $isCollapsed = false;

    /**
     * @param  array<int, mixed>  $items
     *
     * @throws InvalidArgumentException When the list holds a tab or another section.
     */
    public function __construct(public readonly string $label, array $items)
    {
        $this->items = self::checkedItems($items, [Field::class, Columns::class, Heading::class, Note::class], "The [{$label}] section");
    }

    /**
     * Create a new section, holding fields, columns, headings and notes.
     *
     * @param  array<int, Field|LayoutElement>  $items
     */
    public static function make(string $label, array $items): static
    {
        return new static($label, $items);
    }

    /**
     * Show a line of text under the title.
     */
    public function description(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Let people close and open the section on the form. The detail page always shows it.
     */
    public function collapsible(bool $isCollapsible = true): static
    {
        $this->isCollapsible = $isCollapsible;
        $this->isCollapsed = $isCollapsible && $this->isCollapsed;

        return $this;
    }

    /**
     * Start the form with the section closed. It opens when one of its fields has an error.
     */
    public function collapsed(bool $isCollapsed = true): static
    {
        $this->isCollapsed = $isCollapsed;
        $this->isCollapsible = $isCollapsed || $this->isCollapsible;

        return $this;
    }

    public function items(): array
    {
        return $this->items;
    }

    public function toDefinition(): array
    {
        return [
            'type' => 'section',
            'label' => $this->label,
            'description' => $this->description,
            'collapsible' => $this->isCollapsible,
            'collapsed' => $this->isCollapsed,
        ];
    }
}
