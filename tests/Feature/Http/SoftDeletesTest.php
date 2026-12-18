<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Filters\BooleanFilter;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Tests\Fixtures\Note;
use WebtopUs\Admin\Tests\Fixtures\NotePolicy;
use WebtopUs\Admin\Tests\Fixtures\NoteResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Note::class, NotePolicy::class);
    Admin::resources([NoteResource::class]);
    Storage::fake('notes');
});

afterEach(function () {
    NoteResource::reset();
});

/**
 * A note with a stored attachment, soft deleted unless told otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function trashedNote(array $attributes = [], bool $trashed = true): Note
{
    Storage::disk('notes')->put('attachments/report.pdf', 'pdf');

    $note = Note::query()->create(['title' => 'Old note', 'attachment' => 'attachments/report.pdf', ...$attributes]);

    if ($trashed) {
        $note->delete();
    }

    return $note;
}

describe('listing', function () {
    it('hides soft deleted records, and lists only them in the recycle bin', function () {
        actingAs(User::named('viewer'), 'admin');
        Note::query()->create(['title' => 'Live']);
        trashedNote(['title' => 'Gone']);

        getJson(route('admin.api.records.index', 'notes'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Live')
            ->assertJsonPath('data.0.trashed', false);

        getJson(route('admin.api.records.index', ['notes', 'trashed' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Gone')
            ->assertJsonPath('data.0.trashed', true);

        getJson(route('admin.api.records.index', ['notes', 'trashed' => 0]))
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Live');
    });

    it('keeps the resource scope, the search and the filters in the recycle bin', function () {
        NoteResource::$filters = [BooleanFilter::make('Private', 'is_private')];
        actingAs(User::named('viewer'), 'admin');
        trashedNote(['title' => 'Private apples', 'is_private' => true]);
        trashedNote(['title' => 'Apples']);
        trashedNote(['title' => 'Pears']);

        getJson(route('admin.api.records.index', ['notes', 'search' => 'ap', 'trashed' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Apples');

        getJson(route('admin.api.records.index', ['notes', 'filters[is_private]' => 1, 'trashed' => 1]))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    });

    it('refuses a trashed value that is not a boolean', function () {
        actingAs(User::named('viewer'), 'admin');

        getJson(route('admin.api.records.index', ['notes', 'trashed' => 'everything']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('trashed');
    });

    it('exports the recycle bin', function () {
        NoteResource::$exports = true;
        actingAs(User::named('viewer'), 'admin');
        Note::query()->create(['title' => 'Live']);
        trashedNote(['title' => 'Gone']);

        $csv = getJson(route('admin.api.export', ['notes', 'format' => 'csv', 'scope' => 'all', 'trashed' => 1]))
            ->assertOk()
            ->streamedContent();

        expect($csv)->toContain('Gone')->not->toContain('Live');
    });

    it('offers only restore and permanent delete for a deleted row', function () {
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote();

        getJson(route('admin.api.records.index', ['notes', 'trashed' => 1]))
            ->assertOk()
            ->assertJsonPath('data.0.id', $note->getKey())
            ->assertJsonPath('data.0.deleted_at', $note->fresh()?->deleted_at?->format(DATE_ATOM))
            ->assertJsonPath('data.0.abilities.update', false)
            ->assertJsonPath('data.0.abilities.delete', false)
            ->assertJsonPath('data.0.abilities.restore', true)
            ->assertJsonPath('data.0.abilities.force_delete', true)
            ->assertJsonPath('data.0.actions', []);
    });

    it('offers neither restore nor permanent delete for a record that is not deleted', function () {
        actingAs(User::named('editor'), 'admin');
        Note::query()->create(['title' => 'Live']);

        getJson(route('admin.api.records.index', 'notes'))
            ->assertJsonPath('data.0.abilities.delete', true)
            ->assertJsonPath('data.0.abilities.restore', false)
            ->assertJsonPath('data.0.abilities.force_delete', false)
            ->assertJsonPath('data.0.actions.0.key', 'touch');
    });

    it('does not offer restore or permanent delete to a viewer', function () {
        actingAs(User::named('viewer'), 'admin');
        trashedNote();

        getJson(route('admin.api.records.index', ['notes', 'trashed' => 1]))
            ->assertJsonPath('data.0.abilities.restore', false)
            ->assertJsonPath('data.0.abilities.force_delete', false);
    });
});

describe('definition', function () {
    it('marks a resource whose model soft deletes, without adding a filter', function () {
        actingAs(User::named('viewer'), 'admin');

        getJson(route('admin.api.resources.show', 'notes'))
            ->assertOk()
            ->assertJsonPath('data.soft_deletes', true)
            ->assertJsonPath('data.filters', []);
    });

    it('says deleted records can be restored in the bulk delete confirmation', function () {
        actingAs(User::named('editor'), 'admin');

        getJson(route('admin.api.resources.show', 'notes'))
            ->assertJsonPath('data.bulk_actions.0.confirm', 'The :count selected records will be deleted. They can be restored from the recycle bin.');
    });

    it('has no recycle bin for a model without soft deletes', function () {
        actingAs(User::named('viewer'), 'admin');

        getJson(route('admin.api.resources.show', 'posts'))->assertJsonPath('data.soft_deletes', false);

        getJson(route('admin.api.records.index', ['posts', 'trashed' => 1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('trashed');
    });

    it('turns every soft delete feature off when softDeletes() is false', function () {
        NoteResource::$softDeletes = false;
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote();

        getJson(route('admin.api.resources.show', 'notes'))->assertJsonPath('data.soft_deletes', false);
        getJson(route('admin.api.records.index', ['notes', 'trashed' => 1]))->assertUnprocessable();
        getJson(route('admin.api.records.show', ['notes', $note]))->assertNotFound();
        postJson(route('admin.api.records.restore', ['notes', $note]))->assertNotFound();
        deleteJson(route('admin.api.records.force-delete', ['notes', $note]))->assertNotFound();

        assertDatabaseHas('notes', ['id' => $note->getKey()]);
    });
});

describe('reading a deleted record', function () {
    it('shows a deleted record on its page and in its history', function () {
        actingAs(User::named('viewer'), 'admin');
        $note = trashedNote();

        getJson(route('admin.api.records.show', ['notes', $note]))
            ->assertOk()
            ->assertJsonPath('data.title', 'Old note')
            ->assertJsonPath('data.trashed', true);

        getJson(route('admin.api.records.audit', ['notes', $note]))->assertOk();
    });

    it('refuses to edit or run actions on a deleted record', function () {
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote();

        getJson(route('admin.api.records.edit', ['notes', $note]))->assertNotFound();
        putJson(route('admin.api.records.update', ['notes', $note]), ['title' => 'New'])->assertNotFound();
        patchJson(route('admin.api.records.fields.update', ['notes', $note, 'title']), ['title' => 'New'])->assertNotFound();
        postJson(route('admin.api.records.actions.run', ['notes', $note, 'touch']))->assertNotFound();
        deleteJson(route('admin.api.records.destroy', ['notes', $note]))->assertNotFound();
        postJson(route('admin.api.bulk-actions.run', ['notes', 'delete']), ['ids' => [$note->getKey()]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ids');

        expect($note->fresh()?->title)->toBe('Old note');
    });

    it('keeps a record outside the resource query hidden, even when deleted', function () {
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote(['is_private' => true]);

        getJson(route('admin.api.records.show', ['notes', $note]))->assertNotFound();
        postJson(route('admin.api.records.restore', ['notes', $note]))->assertNotFound();
        deleteJson(route('admin.api.records.force-delete', ['notes', $note]))->assertNotFound();
    });
});

describe('deleting', function () {
    it('soft deletes a record and keeps its file, so it can be restored', function () {
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote(trashed: false);

        deleteJson(route('admin.api.records.destroy', ['notes', $note]))->assertNoContent();

        expect($note->fresh()?->trashed())->toBeTrue()
            ->and(Storage::disk('notes')->exists('attachments/report.pdf'))->toBeTrue();
    });

    it('keeps the files of records deleted together', function () {
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote(trashed: false);

        postJson(route('admin.api.bulk-actions.run', ['notes', 'delete']), ['ids' => [$note->getKey()]])->assertOk();

        expect($note->fresh()?->trashed())->toBeTrue()
            ->and(Storage::disk('notes')->exists('attachments/report.pdf'))->toBeTrue();
    });
});

describe('restoring', function () {
    it('restores a deleted record and records it in the history', function () {
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote();

        postJson(route('admin.api.records.restore', ['notes', $note]))
            ->assertOk()
            ->assertJsonPath('data.id', $note->getKey())
            ->assertJsonPath('data.trashed', false)
            ->assertJsonPath('data.abilities.update', true)
            ->assertJsonPath('message', 'Restored Old note');

        expect($note->fresh()?->trashed())->toBeFalse()
            ->and(AdminAuditLog::query()->where('event', 'restored')->where('auditable_id', (string) $note->getKey())->exists())->toBeTrue();
    });

    it('refuses to restore without the restore ability', function () {
        actingAs(User::named('viewer'), 'admin');
        $note = trashedNote();

        postJson(route('admin.api.records.restore', ['notes', $note]))->assertForbidden();

        expect($note->fresh()?->trashed())->toBeTrue();
    });

    it('refuses to restore when the resource denies it', function () {
        NoteResource::$denied = [RecordAction::Restore];
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote();

        postJson(route('admin.api.records.restore', ['notes', $note]))->assertForbidden();
        getJson(route('admin.api.records.show', ['notes', $note]))->assertJsonPath('data.abilities.restore', false);
    });

    it('refuses a record that is not deleted', function () {
        actingAs(User::named('editor'), 'admin');
        $note = Note::query()->create(['title' => 'Live']);

        postJson(route('admin.api.records.restore', ['notes', $note]))->assertNotFound();
    });

    it('refuses guests', function () {
        $note = trashedNote();

        postJson(route('admin.api.records.restore', ['notes', $note]))->assertUnauthorized();
    });

    it('refuses a policy without restore and forceDelete methods', function () {
        Gate::policy(Note::class, OpenPolicy::class);
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote();

        getJson(route('admin.api.records.show', ['notes', $note]))
            ->assertJsonPath('data.abilities.restore', false)
            ->assertJsonPath('data.abilities.force_delete', false);
        postJson(route('admin.api.records.restore', ['notes', $note]))->assertForbidden();
        deleteJson(route('admin.api.records.force-delete', ['notes', $note]))->assertForbidden();
    });
});

describe('deleting permanently', function () {
    it('removes a deleted record, its file, and records it in the history', function () {
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote();

        deleteJson(route('admin.api.records.force-delete', ['notes', $note]))->assertNoContent();

        assertDatabaseMissing('notes', ['id' => $note->getKey()]);
        expect(Storage::disk('notes')->exists('attachments/report.pdf'))->toBeFalse()
            ->and(AdminAuditLog::query()->where('event', 'force_deleted')->where('auditable_id', (string) $note->getKey())->exists())->toBeTrue();
    });

    it('refuses without the forceDelete ability, and keeps the record and its file', function () {
        actingAs(User::named('viewer'), 'admin');
        $note = trashedNote();

        deleteJson(route('admin.api.records.force-delete', ['notes', $note]))->assertForbidden();

        assertDatabaseHas('notes', ['id' => $note->getKey()]);
        expect(Storage::disk('notes')->exists('attachments/report.pdf'))->toBeTrue();
    });

    it('refuses a record that is not deleted', function () {
        actingAs(User::named('editor'), 'admin');
        $note = Note::query()->create(['title' => 'Live']);

        deleteJson(route('admin.api.records.force-delete', ['notes', $note]))->assertNotFound();

        assertDatabaseHas('notes', ['id' => $note->getKey(), 'deleted_at' => null]);
    });

    it('returns 404 for a model without soft deletes', function () {
        actingAs(User::named('editor'), 'admin');
        $post = Post::factory()->create();

        deleteJson(route('admin.api.records.force-delete', ['posts', $post]))->assertNotFound();
        postJson(route('admin.api.records.restore', ['posts', $post]))->assertNotFound();
    });
});

describe('emptying the recycle bin', function () {
    it('permanently deletes every deleted record in scope, with its files, and records each', function () {
        actingAs(User::named('editor'), 'admin');
        Storage::disk('notes')->put('attachments/first.pdf', 'pdf');
        Storage::disk('notes')->put('attachments/second.pdf', 'pdf');
        $first = trashedNote(['title' => 'First', 'attachment' => 'attachments/first.pdf']);
        $second = trashedNote(['title' => 'Second', 'attachment' => 'attachments/second.pdf']);
        $live = Note::query()->create(['title' => 'Live']);
        $private = trashedNote(['title' => 'Private', 'is_private' => true]);

        deleteJson(route('admin.api.trash.empty', 'notes'))
            ->assertOk()
            ->assertJsonPath('data', ['deleted' => 2, 'kept' => 0])
            ->assertJsonPath('message', 'Permanently deleted 2 notes.');

        assertDatabaseMissing('notes', ['id' => $first->getKey()]);
        assertDatabaseMissing('notes', ['id' => $second->getKey()]);
        assertDatabaseHas('notes', ['id' => $live->getKey()]);
        assertDatabaseHas('notes', ['id' => $private->getKey()]);
        Storage::disk('notes')->assertMissing(['attachments/first.pdf', 'attachments/second.pdf']);
        Storage::disk('notes')->assertExists('attachments/report.pdf');
        expect(AdminAuditLog::query()->where('event', 'force_deleted')->pluck('meta')->all())
            ->toHaveCount(2)
            ->each->toMatchArray(['empty_bin' => true]);
    });

    it('keeps the records whose policy refuses a permanent delete', function () {
        Gate::policy(Note::class, OpenPolicy::class);
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote();

        deleteJson(route('admin.api.trash.empty', 'notes'))
            ->assertOk()
            ->assertJsonPath('data', ['deleted' => 0, 'kept' => 1])
            ->assertJsonPath('message', 'Permanently deleted 0 notes. One record you may not delete was kept.');

        assertDatabaseHas('notes', ['id' => $note->getKey()]);
    });

    it('refuses when the resource denies permanent deletes', function () {
        NoteResource::$denied = [RecordAction::ForceDelete];
        actingAs(User::named('editor'), 'admin');
        $note = trashedNote();

        deleteJson(route('admin.api.trash.empty', 'notes'))->assertForbidden();

        assertDatabaseHas('notes', ['id' => $note->getKey()]);
    });

    it('returns 404 for a resource without soft deletes, and refuses guests', function () {
        deleteJson(route('admin.api.trash.empty', 'notes'))->assertUnauthorized();

        actingAs(User::named('editor'), 'admin');

        deleteJson(route('admin.api.trash.empty', 'posts'))->assertNotFound();
    });
});
