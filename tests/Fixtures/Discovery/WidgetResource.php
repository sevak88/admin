<?php

namespace WebtopUs\Admin\Tests\Fixtures\Discovery;

use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Tests\Fixtures\Post;

class WidgetResource extends Resource
{
    public static function model(): string
    {
        return Post::class;
    }

    public function fields(): array
    {
        return [];
    }
}
