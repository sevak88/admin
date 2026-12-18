<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Email;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Fields\Url;
use WebtopUs\Admin\Resource;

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
