<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Email;
use Sevak88\Admin\Fields\Select;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Fields\Url;
use Sevak88\Admin\Resource;

class ContactResource extends Resource
{
    public static function model(): string
    {
        return Contact::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('name');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required']),
            Email::make('Email')->sortable()->searchable(),
            Url::make('Website'),
            Select::make('Tags')->options(['news' => 'News', 'sale' => 'Sale', 'vip' => 'VIP'])->multiple()->rules(['max:2'])->sortable()->searchable(),
            Select::make('Topics')->options([1 => 'Design', 2 => 'Code'])->multiple()->rules(['required']),
        ];
    }
}
