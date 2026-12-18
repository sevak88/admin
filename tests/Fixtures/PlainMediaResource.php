<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Fields\Media;
use WebtopUs\Admin\Resource;

/**
 * A media field on a model without the media library, which must be refused.
 */
class PlainMediaResource extends Resource
{
    public static function model(): string
    {
        return Document::class;
    }

    public function fields(): array
    {
        return [Media::make('Cover')];
    }
}
