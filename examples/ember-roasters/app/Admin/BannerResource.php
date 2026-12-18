<?php

namespace App\Admin;

use App\Models\Banner;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Fields\Boolean;
use WebtopUs\Admin\Fields\DateRange;
use WebtopUs\Admin\Fields\FileManager;
use WebtopUs\Admin\Fields\Select;
use WebtopUs\Admin\Fields\Text;
use WebtopUs\Admin\Fields\Url;
use WebtopUs\Admin\Resource;

class BannerResource extends Resource
{
    public static function model(): string
    {
        return Banner::class;
    }

    public function icon(): string
    {
        return 'image';
    }

    public function group(): ?string
    {
        return 'marketing';
    }

    public function title(Model $record): string
    {
        return (string) $record->getAttribute('title');
    }

    /**
     * @return array<string, string>
     */
    public function views(): array
    {
        return ['create' => 'banners/Create.vue'];
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->rules(['required', 'string', 'max:120'])->sortable()->searchable(),
            Select::make('Placement')->options(self::PLACEMENTS)->badges(['home' => 'blue', 'shop' => 'purple', 'newsletter' => 'amber'])->default('home')->rules(['required']),
            FileManager::make('Image')->disk('public')->root('media')->images()->rules(['required', 'max:5120'])
                ->help('Pick a photo from the media library, or upload a new one. 1600 by 600 pixels works best.'),
            Url::make('Link')->rules(['nullable', 'max:255'])->help('Where the banner leads, such as a product or a collection.'),
            Boolean::make('Active', 'is_active'),
            DateRange::make('Shown', 'starts_on')->endsAt('ends_on')->openEnded()->sortable()
                ->help('Leave the end open to show it until further notice.'),
        ];
    }

    private const PLACEMENTS = ['home' => 'Home page', 'shop' => 'Shop', 'newsletter' => 'Newsletter'];
}
