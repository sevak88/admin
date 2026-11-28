<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\HasOne;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

/**
 * Categories with one accessory, and their newest accessory through a scoped resource.
 */
class CategoryWithAccessoryResource extends Resource
{
    public static function model(): string
    {
        return Category::class;
    }

    public static function uriKey(): string
    {
        return 'categories-with-accessory';
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required']),
            HasOne::make('Accessory')->resource(AccessoryResource::class),
            HasOne::make('Newest accessory', 'newestAccessory')->resource(ScopedAccessoryResource::class),
        ];
    }
}
