<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * `settings` has an array cast, and `raw` holds JSON as plain text. The first range has date casts, and the others none.
 */
class Campaign extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['settings' => 'array', 'starts_on' => 'date', 'ends_on' => 'date'];
    }
}
