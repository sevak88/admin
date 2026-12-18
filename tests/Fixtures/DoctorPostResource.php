<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Fields\BelongsTo;
use WebtopUs\Admin\Fields\Text;

/**
 * Sorts by a column the table lacks, and names a relationship the model lacks, for admin:doctor.
 */
class DoctorPostResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'doctor-posts';
    }

    public function fields(): array
    {
        return [
            Text::make('Title')->sortable(),
            Text::make('Rank')->sortable(),
            BelongsTo::make('Author')->resource(PostResource::class),
        ];
    }
}
