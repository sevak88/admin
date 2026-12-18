<?php

namespace WebtopUs\Admin\Fields;

class Url extends Field
{
    /** Schemes a value may use, so a stored link can never run script when clicked. */
    public const SCHEMES = ['http', 'https'];

    public function component(): string
    {
        return 'url';
    }

    protected function typeRules(): array
    {
        return ['string', 'url:'.implode(',', self::SCHEMES)];
    }
}
