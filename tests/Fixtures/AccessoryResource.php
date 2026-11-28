<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\BelongsTo;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Resource;

class AccessoryResource extends Resource
{
    public static function model(): string
    {
        return Accessory::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required']),
            BelongsTo::make('Category')->resource(CategoryResource::class)->rules(['required']),
        ];
    }
}
