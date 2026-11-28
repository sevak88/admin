<?php

namespace Sevak88\Admin\Fields;

use Illuminate\Support\Str;
use InvalidArgumentException;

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

    /** @var array<int, Field> */
    private readonly array $fields;

    /**
     * @param  array<int, Field|Tab>  $fields
     *
     * @throws InvalidArgumentException When the list holds another tab.
     */
    public function __construct(public readonly string $label, array $fields)
    {
        $this->fields = array_values(array_map(function (Field|Tab $field) use ($label): Field {
            if ($field instanceof Tab) {
                throw new InvalidArgumentException("The [{$label}] tab can only hold fields. Tabs cannot be nested.");
            }

            return $field;
        }, $fields));

        $this->key = Str::slug($label) ?: 'tab';
    }

    /**
     * Create a new tab.
     *
     * @param  array<int, Field|Tab>  $fields
     */
    public static function make(string $label, array $fields): static
    {
        return new static($label, $fields);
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
     * @return array<int, Field>
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /**
     * @return array{key: string, label: string}
     */
    public function toDefinition(): array
    {
        return ['key' => $this->key, 'label' => $this->label];
    }
}
