<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * `tags` has an array cast, and `topics` is plain JSON text, to cover both ways a multiple select is stored.
 */
class Contact extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tags' => 'array'];
    }
}
