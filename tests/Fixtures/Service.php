<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * `price` is a decimal column and `fee` holds integer cents, to cover both ways a price is stored.
 */
class Service extends Model
{
    protected $guarded = [];
}
