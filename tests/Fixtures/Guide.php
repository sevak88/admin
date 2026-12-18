<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * `faq` and `tips` have array casts, and `steps` is plain JSON text, to cover both ways a repeater is stored.
 */
class Guide extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['faq' => 'array', 'tips' => 'array'];
    }
}
