<?php

namespace WebtopUs\Admin\Tests\Fixtures;

/**
 * Notes, which are soft deleted, with Blade views for the record's page and edit screen.
 */
class ViewedNoteResource extends NoteResource
{
    public static function uriKey(): string
    {
        return 'viewed-notes';
    }

    public function views(): array
    {
        return ['show' => 'posts.screen', 'edit' => 'posts.screen'];
    }
}
