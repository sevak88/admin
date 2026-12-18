<?php

namespace App\Admin\Fields;

use WebtopUs\Admin\Fields\Field;

class ColorPicker extends Field
{
    public function component(): string
    {
        return 'color-picker';
    }

    protected function typeRules(): array
    {
        return ['regex:/^#[0-9a-f]{6}$/i'];
    }
}
