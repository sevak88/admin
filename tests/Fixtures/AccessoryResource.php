<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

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
