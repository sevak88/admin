<?php

namespace WebtopUs\Admin\Fields;

use InvalidArgumentException;

/**
 * Fields side by side on the form, stacked on phones. The detail page lists them as usual.
 *
 * @phpstan-consistent-constructor
 */
class Columns extends LayoutElement
{
    public const MAX = 4;

    /** @var list<Field|LayoutElement> */
    private readonly array $items;

    private int $columns;

    /**
     * @param  array<int, mixed>  $items
     *
     * @throws InvalidArgumentException When the list holds anything but fields.
     */
    public function __construct(array $items)
    {
        $this->items = self::checkedItems($items, [Field::class], 'A columns element');
        $this->columns = max(2, min(count($this->items), self::MAX));
    }

    /**
     * Create columns, one for each field up to 4. More fields continue on the next row.
     *
     * @param  array<int, Field>  $items
     */
    public static function make(array $items): static
    {
        return new static($items);
    }

    /**
     * Set the number of columns, from 2 to 4.
     *
     * @throws InvalidArgumentException When it is outside that.
     */
    public function columns(int $columns): static
    {
        if ($columns < 2 || $columns > self::MAX) {
            throw new InvalidArgumentException('A form has 2 to '.self::MAX." columns, [{$columns}] given.");
        }

        $this->columns = $columns;

        return $this;
    }

    public function items(): array
    {
        return $this->items;
    }

    public function toDefinition(): array
    {
        return ['type' => 'columns', 'columns' => $this->columns];
    }
}
