<?php

namespace WebtopUs\Admin\Tests\Fixtures;

/**
 * Everyone reads notes, and only editors change, delete, restore or permanently delete them.
 */
class NotePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Note $note): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isEditor();
    }

    public function update(User $user, Note $note): bool
    {
        return $user->isEditor();
    }

    public function delete(User $user, Note $note): bool
    {
        return $user->isEditor();
    }

    public function restore(User $user, Note $note): bool
    {
        return $user->isEditor();
    }

    public function forceDelete(User $user, Note $note): bool
    {
        return $user->isEditor();
    }
}
