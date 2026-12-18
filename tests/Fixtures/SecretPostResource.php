<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Fields\Secret;
use WebtopUs\Admin\Fields\Text;

/**
 * Posts whose draft token is a clearable secret.
 */
class SecretPostResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'secret-posts';
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'string', 'max:255']),
            Text::make('Slug')->rules(['required', 'string']),
            Secret::make('Draft Token')->rules(['max:64'])->clearable(),
        ];
    }
}
