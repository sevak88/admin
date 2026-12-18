<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;

/**
 * Accessories named Hidden are outside its query.
 */
class ScopedAccessoryResource extends AccessoryResource
{
    public static function uriKey(): string
    {
        return 'scoped-accessories';
    }

    public function query(): Builder
    {
        return parent::query()->where('name', '!=', 'Hidden');
    }
}
