<?php

namespace WebtopUs\Admin\Fields;

class DateTime extends Date
{
    public function component(): string
    {
        return 'datetime';
    }

    protected function inputFormat(): string
    {
        return 'Y-m-d\TH:i';
    }

    protected function storageFormat(): string
    {
        return 'Y-m-d H:i:s';
    }
}
