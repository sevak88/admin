<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * `depot` is a point in a JSON column with an array cast, and `dock` one stored as JSON text.
 */
class Shop extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['depot' => 'array'];
    }
}
