<?php

namespace WebtopUs\Admin\Fields;

use LogicException;

/**
 * A number chosen on a range from 0 to 100, unless min() and max() say otherwise.
 */
class Slider extends Number
{
    public function __construct(string $label, ?string $attribute = null)
    {
        parent::__construct($label, $attribute);

        $this->min(0)->max(100)->step(1);
    }

    public function component(): string
    {
        return 'slider';
    }

    /**
     * @throws LogicException When the range or the step cannot be drawn.
     */
    public function meta(): array
    {
        $meta = parent::meta();

        if ($meta['min'] >= $meta['max'] || $meta['step'] <= 0) {
            throw new LogicException("The [{$this->attribute}] slider needs a min() below its max() and a step() above 0.");
        }

        return $meta;
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }
}
