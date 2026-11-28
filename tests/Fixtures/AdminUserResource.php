<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Sevak88\Admin\Fields\Password;
use Sevak88\Admin\Fields\Text;
use Sevak88\Admin\Models\AdminUser;
use Sevak88\Admin\Resource;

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
