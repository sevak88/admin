<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Actions\Duplicate;
use WebtopUs\Admin\Fields\Number;
use WebtopUs\Admin\Fields\Secret;
use WebtopUs\Admin\Fields\Text;

/**
 * Slugged posts with duplication. Set $duplicate to change it, or to null to turn it off.
 */
class DuplicatePostResource extends SluggedPostResource
{
    public static ?Duplicate $duplicate = null;

    public static bool $usesDefaultDuplicate = true;

    public static function uriKey(): string
    {
        return 'duplicate-posts';
    }

    public function fields(): array
    {
        return [
            ...parent::fields(),
            Text::make('Body'),
            Number::make('Views')->readonly(),
            Secret::make('Draft Token'),
        ];
    }

    public function duplicate(): ?Duplicate
    {
        return self::$usesDefaultDuplicate ? Duplicate::make() : self::$duplicate;
    }

    public static function reset(): void
    {
        self::$duplicate = null;
        self::$usesDefaultDuplicate = true;
    }
}
