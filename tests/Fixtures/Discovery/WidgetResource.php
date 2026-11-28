<?php

namespace Sevak88\Admin\Tests\Fixtures\Discovery;

use Sevak88\Admin\Resource;
use Sevak88\Admin\Tests\Fixtures\Post;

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
