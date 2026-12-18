<?php

namespace WebtopUs\Admin\Fields;

use WebtopUs\Admin\Fields\Concerns\HasAffixes;

class Text extends Field
{
    use HasAffixes;

    public function component(): string
    {
        return 'text';
    }

    public function meta(): array
    {
        return $this->affixes();
    }
}
