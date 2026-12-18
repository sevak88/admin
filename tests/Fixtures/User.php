<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];

    public function isEditor(): bool
    {
        return $this->getAttribute('name') === 'editor';
    }

    public function isAdmin(): bool
    {
        return $this->getAttribute('name') !== 'outsider';
    }

    public static function named(string $name): self
    {
        return self::query()->create([
            'name' => $name,
            'email' => "{$name}@example.test",
            'password' => 'password',
        ]);
    }
}
