<?php

namespace WebtopUs\Admin\Tests\Fixtures;

/**
 * Posts whose screens are replaced by $views. Its Blade fixtures are in tests/Fixtures/views.
 */
class ViewedPostResource extends AuditPostResource
{
    /** @var array<string, string> */
    public static array $views = [];

    public static function uriKey(): string
    {
        return 'viewed-posts';
    }

    public function views(): array
    {
        return self::$views;
    }
}
