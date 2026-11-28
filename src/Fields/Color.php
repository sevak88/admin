<?php

namespace Sevak88\Admin\Fields;

class Color extends Field
{
    public function component(): string
    {
        return 'color';
    }

    protected function typeRules(): array
    {
        return ['regex:/^#[0-9a-f]{6}$/i'];
    }
}
