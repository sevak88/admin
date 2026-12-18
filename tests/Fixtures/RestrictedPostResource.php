<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\RecordAction;

class RestrictedPostResource extends PostResource
{
    /** @var array<int, RecordAction> */
    public static array $denied = [];

    public static function uriKey(): string
    {
        return 'restricted-posts';
    }

    public function deniedActions(): array
    {
        return self::$denied;
    }
}
