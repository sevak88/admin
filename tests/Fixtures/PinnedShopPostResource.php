<?php

namespace WebtopUs\Admin\Tests\Fixtures;

/**
 * Posts listed first in the sidebar's shop group, by navigationOrder().
 */
class PinnedShopPostResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'pinned-shop-posts';
    }

    public function group(): ?string
    {
        return 'shop';
    }

    public function navigationOrder(): int
    {
        return -1;
    }
}
