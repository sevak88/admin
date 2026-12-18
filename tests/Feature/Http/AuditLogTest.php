<?php

use Illuminate\Support\Facades\DB;
use WebtopUs\Admin\Audit\Audit;
use WebtopUs\Admin\Audit\AuditEvent;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Tests\Fixtures\AuditPostResource;
use WebtopUs\Admin\Tests\Fixtures\Post;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\travelTo;

beforeEach(function () {
    configureHostApplication();
    Admin::resources([AuditPostResource::class]);
    AuditPostResource::reset();
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    AuditPostResource::reset();
});

function auditedPost(array $attributes = []): Post
{
    return Post::factory()->create(['title' => 'Hello', 'slug' => 'hello', 'body' => 'Text', 'views' => 3, 'draft_token' => 'token-1', ...$attributes]);
}

function useAudit(?Audit $audit): void
{
    AuditPostResource::$usesDefaultAudit = false;
    AuditPostResource::$audit = $audit;
}

/**
 * @param  array<string, mixed>  $values
 */
function updateAuditedPost(Post $post, array $values): void
{
    putJson(route('admin.api.records.update', ['audit-posts', $post]), [
        'title' => $post->title, 'slug' => $post->slug, 'body' => $post->body, 'draft_token' => $post->draft_token, ...$values,
    ])->assertOk();
}

function lastAuditEntry(): AdminAuditLog
{
    return AdminAuditLog::query()->latest('id')->firstOrFail();
}

describe('off by default', function () {
    it('records nothing and offers no history for a resource without audit()', function () {
        $post = auditedPost();

        putJson(route('admin.api.records.update', ['posts', $post]), ['title' => 'New', 'slug' => 'hello'])->assertOk();
        deleteJson(route('admin.api.records.destroy', ['posts', $post]))->assertNoContent();

        expect(AdminAuditLog::query()->count())->toBe(0);
        getJson(route('admin.api.records.audit', ['posts', auditedPost(['slug' => 'other'])]))->assertNotFound();
    });

    it('offers the history on list and detail records only when the resource is audited', function () {
        $post = auditedPost();

        getJson(route('admin.api.records.show', ['posts', $post]))->assertJsonPath('data.abilities.audit', false);
        getJson(route('admin.api.records.show', ['audit-posts', $post]))->assertJsonPath('data.abilities.audit', true);
        getJson(route('admin.api.records.index', 'audit-posts'))->assertJsonPath('data.0.abilities.audit', true);
        getJson(route('admin.api.records.edit', ['audit-posts', $post]))->assertJsonPath('data.abilities.audit', false);
    });
});

describe('recording', function () {
    it('records a created record with its values, the admin and the IP address', function () {
        postJson(route('admin.api.records.store', 'audit-posts'), ['title' => 'Hello', 'slug' => 'hello', 'body' => 'Text'])->assertCreated();

        $entry = lastAuditEntry();

        expect($entry->only(['resource', 'auditable_type', 'event', 'user_name', 'ip_address']))->toBe([
            'resource' => 'audit-posts',
            'auditable_type' => Post::class,
            'event' => 'created',
            'user_name' => 'editor',
            'ip_address' => '127.0.0.1',
        ])
            ->and($entry->auditable_id)->toBe((string) Post::query()->value('id'))
            ->and($entry->user_id)->not->toBeNull()
            ->and($entry->changes['title'])->toBe(['label' => 'Title', 'old' => null, 'new' => 'Hello', 'old_label' => null, 'new_label' => null])
            ->and(array_keys($entry->changes))->toBe(['title', 'slug', 'body', 'views']);
    });

    it('records only the fields an edit changed, and nothing when nothing changed', function () {
        $post = auditedPost();

        updateAuditedPost($post, ['title' => 'Hello again']);

        expect(lastAuditEntry()->event)->toBe('updated')
            ->and(lastAuditEntry()->changes)->toBe(['title' => ['label' => 'Title', 'old' => 'Hello', 'new' => 'Hello again', 'old_label' => null, 'new_label' => null]]);

        updateAuditedPost($post->refresh(), []);

        expect(AdminAuditLog::query()->count())->toBe(1);
    });

    it('notes a change to a field hidden from the detail page without storing its values', function () {
        $post = auditedPost();

        updateAuditedPost($post, ['draft_token' => 'token-2']);

        expect(lastAuditEntry()->changes)->toBe(['draft_token' => ['label' => 'Draft Token', 'masked' => true]])
            ->and(DB::table('admin_audit_logs')->value('changes'))->not->toContain('token-1')->not->toContain('token-2');
    });

    it('records inline edits', function () {
        $post = auditedPost();

        patchJson(route('admin.api.records.fields.update', ['audit-posts', $post, 'title']), ['title' => 'Inline'])->assertOk();

        expect(lastAuditEntry()->event)->toBe('updated')
            ->and(lastAuditEntry()->changes['title']['new'])->toBe('Inline')
            ->and(lastAuditEntry()->meta)->toBe(['inline' => 'title']);
    });

    it('records a deleted record with its last values', function () {
        $post = auditedPost();

        deleteJson(route('admin.api.records.destroy', ['audit-posts', $post]))->assertNoContent();

        expect(lastAuditEntry()->event)->toBe('deleted')
            ->and(lastAuditEntry()->auditable_id)->toBe((string) $post->getKey())
            ->and(lastAuditEntry()->changes['title'])->toMatchArray(['old' => 'Hello', 'new' => null]);
    });

    it('records record actions with what they changed, including one that deletes the record', function () {
        $post = auditedPost();

        postJson(route('admin.api.records.actions.run', ['audit-posts', $post, 'reset-views']))->assertOk();

        expect(lastAuditEntry()->only(['event', 'action']))->toBe(['event' => 'action', 'action' => 'reset-views'])
            ->and(lastAuditEntry()->changes)->toBe(['views' => ['label' => 'Views', 'old' => 3, 'new' => 0, 'old_label' => null, 'new_label' => null]]);

        postJson(route('admin.api.records.actions.run', ['audit-posts', $post, 'remove']))->assertOk();

        expect(lastAuditEntry()->only(['event', 'action', 'changes', 'meta']))->toBe(['event' => 'action', 'action' => 'remove', 'changes' => [], 'meta' => ['deleted' => true]]);
    });

    it('records bulk actions and bulk deletes for every selected record', function () {
        $first = auditedPost();
        $second = auditedPost(['title' => 'World', 'slug' => 'world']);

        postJson(route('admin.api.bulk-actions.run', ['audit-posts', 'shout']), ['ids' => [$first->getKey(), $second->getKey()]])->assertOk();

        expect(AdminAuditLog::query()->where('action', 'shout')->pluck('changes')->map(fn (array $changes) => $changes['title']['new'])->sort()->values()->all())->toBe(['HELLO', 'WORLD']);

        postJson(route('admin.api.bulk-actions.run', ['audit-posts', 'delete']), ['ids' => [$first->getKey(), $second->getKey()]])->assertOk();

        expect(AdminAuditLog::query()->where('event', 'deleted')->count())->toBe(2)
            ->and(lastAuditEntry()->meta)->toBe(['bulk' => true]);
    });

    it('leaves out except() attributes and events that are not chosen', function () {
        useAudit(Audit::make()->except(['body'])->events(AuditEvent::Updated));
        postJson(route('admin.api.records.store', 'audit-posts'), ['title' => 'Hello', 'slug' => 'hello', 'body' => 'Text'])->assertCreated();

        expect(AdminAuditLog::query()->count())->toBe(0);

        $post = Post::query()->firstOrFail();
        updateAuditedPost($post, ['body' => 'Changed']);

        expect(AdminAuditLog::query()->count())->toBe(0);

        updateAuditedPost($post->refresh(), ['title' => 'Renamed', 'body' => 'Again']);

        expect(array_keys(lastAuditEntry()->changes))->toBe(['title']);
    });

    it('stores no IP address with withoutIpAddress()', function () {
        useAudit(Audit::make()->withoutIpAddress());

        updateAuditedPost(auditedPost(), ['title' => 'New']);

        expect(lastAuditEntry()->ip_address)->toBeNull();
    });

    it('throws when except() names no field', function () {
        Audit::make()->except(['missing'])->fieldsFor(new AuditPostResource);
    })->throws(LogicException::class, 'leaves [missing] out of the audit log');
});

describe('history', function () {
    it('lists a record history newest first, a page at a time', function () {
        $post = auditedPost();

        foreach (range(1, 21) as $number) {
            updateAuditedPost($post->refresh(), ['title' => "Title {$number}"]);
        }

        $first = getJson(route('admin.api.records.audit', ['audit-posts', $post]))->assertOk();

        expect($first->json('data'))->toHaveCount(20)
            ->and($first->json('data.0'))->toMatchArray(['event' => 'updated', 'action' => null, 'user' => 'editor'])
            ->and($first->json('data.0.changes.title.new'))->toBe('Title 21')
            ->and($first->json('data.0.created_at'))->toBeString()
            ->and($first->json('meta'))->toBe(['has_more' => true, 'page' => 1]);

        $second = getJson(route('admin.api.records.audit', ['audit-posts', $post, 'page' => 2]))->assertOk();

        expect($second->json('data'))->toHaveCount(1)
            ->and($second->json('meta.has_more'))->toBeFalse();
    });

    it('shows only the history of that record', function () {
        $post = auditedPost();
        $other = auditedPost(['slug' => 'other']);
        updateAuditedPost($other, ['title' => 'Other']);

        expect(getJson(route('admin.api.records.audit', ['audit-posts', $post]))->json('data'))->toBe([]);
    });

    it('refuses admins canView() refuses, guests, and records outside the query', function () {
        $post = auditedPost();
        $editor = auth('admin')->user();
        useAudit(Audit::make()->canView(fn (User $user): bool => $user->isEditor()));

        actingAs(User::named('viewer'), 'admin');
        getJson(route('admin.api.records.audit', ['audit-posts', $post]))->assertForbidden();
        getJson(route('admin.api.records.show', ['audit-posts', $post]))->assertJsonPath('data.abilities.audit', false);

        actingAs($editor, 'admin');
        getJson(route('admin.api.records.audit', ['audit-posts', auditedPost(['slug' => 'gone', 'is_archived' => true])]))->assertNotFound();

        auth('admin')->logout();
        getJson(route('admin.api.records.audit', ['audit-posts', $post]))->assertUnauthorized();
    });
});

describe('pruning', function () {
    it('removes entries older than keep_days, and keeps everything while it is null', function () {
        $post = auditedPost();
        travelTo(now()->subDays(40));
        updateAuditedPost($post, ['title' => 'Old']);
        travelTo(now()->addDays(40));
        updateAuditedPost($post->refresh(), ['title' => 'New']);

        artisan('model:prune', ['--model' => AdminAuditLog::class])->assertSuccessful();

        expect(AdminAuditLog::query()->count())->toBe(2);

        config()->set('admin.audit.keep_days', 30);
        artisan('model:prune', ['--model' => AdminAuditLog::class])->assertSuccessful();

        expect(AdminAuditLog::query()->pluck('changes')->map(fn (array $changes) => $changes['title']['new'])->all())->toBe(['New']);
    });
});
