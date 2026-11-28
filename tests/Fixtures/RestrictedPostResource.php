<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Sevak88\Admin\RecordAction;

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
