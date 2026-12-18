<?php

namespace WebtopUs\Admin\Tests\Fixtures;

class HiddenPost extends Post
{
    protected $table = 'posts';

    protected $hidden = ['internal_notes'];
}
