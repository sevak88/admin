<?php

namespace WebtopUs\Admin\Tests\Fixtures;

/**
 * Everyone reads menu items. Editors change, delete, restore and permanently delete them, except that an item titled Pinned cannot be changed.
 */
class MenuItemPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, MenuItem $item): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isEditor();
    }

    public function update(User $user, MenuItem $item): bool
    {
        return $user->isEditor() && $item->getAttribute('title') !== 'Pinned';
    }

    public function delete(User $user, MenuItem $item): bool
    {
        return $user->isEditor();
    }

    public function restore(User $user, MenuItem $item): bool
    {
        return $user->isEditor();
    }

    public function forceDelete(User $user, MenuItem $item): bool
    {
        return $user->isEditor();
    }
}
