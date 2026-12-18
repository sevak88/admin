<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * `season` is a month stored as text, and `billed_from` one stored as its first day through a date cast.
 */
class Venue extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['markets' => 'array', 'billed_from' => 'date'];
    }
}
