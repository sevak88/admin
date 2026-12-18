<?php

namespace WebtopUs\Admin\Fields;

/**
 * A title between fields on the form. The detail page leaves it out.
 *
 * @phpstan-consistent-constructor
 */
class Heading extends LayoutElement
{
    private ?string $description = null;

    public function __construct(public readonly string $label) {}

    public static function make(string $label): static
    {
        return new static($label);
    }

    /**
     * Show a line of text under the title.
     */
    public function description(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function toDefinition(): array
    {
        return ['type' => 'heading', 'label' => $this->label, 'description' => $this->description];
    }
}
