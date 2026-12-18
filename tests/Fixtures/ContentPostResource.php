<?php

namespace WebtopUs\Admin\Tests\Fixtures;

/**
 * Posts in the sidebar's content group, which nobody declares in some tests.
 */
class ContentPostResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'content-posts';
    }

    public function group(): ?string
    {
        return 'content';
    }
}
