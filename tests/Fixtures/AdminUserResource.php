<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Password;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Models\AdminUser;
use WebtopUs\Admin\Resource;

class AdminUserResource extends Resource
{
    public static function model(): string
    {
        return AdminUser::class;
    }

    public function title(Model $record): string
    {
        return $record->getAttribute('email');
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required', 'string']),
            Text::make('Email')->rules(['required', 'email']),
            Password::make('Password')->rules(['min:8'])->creationRules(['required'])->withGenerator(24),
        ];
    }
}
