<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Fields\MorphMany;

/**
 * Posts with their comments, which CommentResource's MorphTo field points back to.
 */
class CommentedPostResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'commented-posts';
    }

    public function fields(): array
    {
        return [
            ...parent::fields(),
            MorphMany::make('Comments')->resource(CommentResource::class)->attachable()->detachable(),
        ];
    }
}
