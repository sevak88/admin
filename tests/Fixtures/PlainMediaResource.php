<?php

namespace Sevak88\Admin\Tests\Fixtures;

use Sevak88\Admin\Fields\Media;
use Sevak88\Admin\Resource;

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
