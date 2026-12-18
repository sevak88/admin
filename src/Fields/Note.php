<?php

namespace WebtopUs\Admin\Fields;

use InvalidArgumentException;

/**
 * A box of plain text between fields on the form. The detail page leaves it out.
 *
 * @phpstan-consistent-constructor
 */
class Note extends LayoutElement
{
    public const TONES = ['info', 'success', 'warning', 'danger'];

    private string $tone = 'info';

    public function __construct(public readonly string $text) {}

    /**
     * Create a note. The text is plain, and line breaks are kept.
     */
    public static function make(string $text): static
    {
        return new static($text);
    }

    /**
     * Set the colour and icon: info, success, warning or danger.
     *
     * @throws InvalidArgumentException For any other tone.
     */
    public function tone(string $tone): static
    {
        if (! in_array($tone, self::TONES, true)) {
            throw new InvalidArgumentException("Note tone [{$tone}] is not one of: ".implode(', ', self::TONES).'.');
        }

        $this->tone = $tone;

        return $this;
    }

    public function toDefinition(): array
    {
        return ['type' => 'note', 'text' => $this->text, 'tone' => $this->tone];
    }
}
