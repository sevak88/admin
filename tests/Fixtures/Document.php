<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    /**
     * `photos` has an array cast, and `papers` is plain JSON text, to cover both ways a gallery is stored.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['photos' => 'array'];
    }
}
