<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Models\AdminUser;

/**
 * A policy for admin users that refuses to edit posts titled Locked, to show policies still apply with roles.
 */
class AdminPostPolicy
{
    public function viewAny(AdminUser $user): bool
    {
        return true;
    }

    public function view(AdminUser $user, Post $post): bool
    {
        return true;
    }

    public function create(AdminUser $user): bool
    {
        return true;
    }

    public function update(AdminUser $user, Post $post): bool
    {
        return $post->title !== 'Locked';
    }

    public function delete(AdminUser $user, Post $post): bool
    {
        return true;
    }
}
