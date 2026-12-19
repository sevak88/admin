<?php

namespace WebtopUs\Admin\Tests\Fixtures;

/**
 * Everyone may read shops, and only editors may write them.
 */
class ShopPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Shop $shop): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isEditor();
    }

    public function update(User $user, Shop $shop): bool
    {
        return $user->isEditor();
    }
}
