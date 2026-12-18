<?php

namespace WebtopUs\Admin\Tests\Fixtures;

/**
 * Everyone reads chapters. Editors change them, except a chapter titled Pinned.
 */
class ChapterPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Chapter $chapter): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isEditor();
    }

    public function update(User $user, Chapter $chapter): bool
    {
        return $user->isEditor() && $chapter->getAttribute('title') !== 'Pinned';
    }

    public function delete(User $user, Chapter $chapter): bool
    {
        return $user->isEditor();
    }
}
