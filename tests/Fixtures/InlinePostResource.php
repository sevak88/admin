<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\RecordAction;

/**
 * Inline editing on fields(), with no columns() override.
 */
class InlinePostResource extends PostResource
{
    /** @var array<int, RecordAction> */
    public static array $denied = [];

    public static function uriKey(): string
    {
        return 'inline-posts';
    }

    public function deniedActions(): array
    {
        return self::$denied;
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'string', 'max:255'])->inlineEditable(),
            Text::make('Slug')
                ->rules(fn (?Model $record): array => ['required', Rule::unique('posts', 'slug')->ignore($record)])
                ->inlineEditable(),
            Text::make('Body')->hideFromIndex(),
            Text::make('Views')->readonly(),
        ];
    }
}
