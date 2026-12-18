<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    protected function casts(): array
    {
        return [
            'title' => 'array',
            'summary' => 'array',
        ];
    }
}
