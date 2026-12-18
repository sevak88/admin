<?php

namespace WebtopUs\Admin\Tests\Fixtures;

/**
 * Posts in the sidebar's shop group.
 */
class ShopPostResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'shop-posts';
    }

    public function group(): ?string
    {
        return 'shop';
    }
}
