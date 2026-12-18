<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Model;

/**
 * An in-memory model for one repeater item, so sub-fields can use their own resolve() and fill().
 *
 * It has no table and is never saved. Every sub-field attribute is cast as
 * JSON, so values keep their type through a fill and a read.
 *
 * @internal
 */
class RepeaterItem extends Model
{
    /**
     * @param  list<string>  $attributes
     */
    public static function withAttributes(array $attributes): self
    {
        $item = new self;

        $item->mergeCasts(array_fill_keys($attributes, 'json'));

        return $item;
    }

    /**
     * Get every attribute the sub-fields wrote, as plain values.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [];

        foreach (array_keys($this->getAttributes()) as $attribute) {
            $values[$attribute] = $this->getAttribute($attribute);
        }

        return $values;
    }
}
