<?php

namespace WebtopUs\Admin\Tests\Fixtures;

class OpenPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->getAttribute('name') !== 'no-catalog';
    }

    public function view(): bool
    {
        return true;
    }

    public function create(): bool
    {
        return true;
    }

    public function update(): bool
    {
        return true;
    }

    public function delete(): bool
    {
        return true;
    }
}
