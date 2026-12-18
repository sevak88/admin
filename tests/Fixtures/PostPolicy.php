<?php

namespace WebtopUs\Admin\Tests\Fixtures;

class PostPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Post $post): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isEditor();
    }

    public function update(User $user, Post $post): bool
    {
        return $user->isEditor();
    }

    public function delete(User $user, Post $post): bool
    {
        return $user->isEditor();
    }
}
