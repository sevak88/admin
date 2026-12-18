<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Relations\MorphOne as MorphOneRelation;
use WebtopUs\Admin\Fields\Concerns\FindsMorphInverse;

/**
 * The one related record of a parent through a polymorphic relationship, such as a post's featured comment.
 *
 * It works like HasOne, and the relationship also matches the morph type
 * column, so a post never shows a category's record with the same key.
 */
class MorphOne extends HasOne
{
    use FindsMorphInverse;

    public function component(): string
    {
        return 'morph-one';
    }

    protected function relationClass(): string
    {
        return MorphOneRelation::class;
    }
}
