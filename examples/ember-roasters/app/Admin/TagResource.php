<?php

namespace App\Admin;

use App\Models\Tag;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Icon;
use WebtopUs\Admin\Fields\Slug;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Resource;

class TagResource extends Resource
{
    public static function model(): string
    {
        return Tag::class;
    }

    public function icon(): string
    {
        return 'tag';
    }

    public function group(): ?string
    {
        return 'catalog';
    }

    public function title(Model $record): string
    {
        return (string) $record->getAttribute('name');
    }

    /**
     * @return array<string, string>
     */
    public function views(): array
    {
        return ['show' => 'admin.tags.show'];
    }

    public function fields(): array
    {
        return [
            Text::make('Name')->rules(['required', 'string', 'max:60'])->sortable()->searchable(),
            Slug::make('Slug')->from('name')->unique()->rules(['required', 'max:60']),
            Icon::make('Icon')->inlineEditable()->help('Shown next to the tag in the shop.'),
        ];
    }
}
