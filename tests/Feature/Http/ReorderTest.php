<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Ordering\Reorder;
use WebtopUs\Admin\Tests\Fixtures\Chapter;
use WebtopUs\Admin\Tests\Fixtures\ChapterPolicy;
use WebtopUs\Admin\Tests\Fixtures\ChapterResource;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    configureHostApplication();
    Gate::policy(Chapter::class, ChapterPolicy::class);
    Admin::resources([ChapterResource::class]);
    ChapterResource::$reorder = null;
    actingAs(User::named('editor'), 'admin');
});

afterEach(function () {
    ChapterResource::$reorder = null;
});

/**
 * Create chapters titled by the given names, at the given positions.
 *
 * @param  array<string, int|null>  $positions
 * @return array<string, Chapter>
 */
function chapters(array $positions): array
{
    $created = [];

    foreach ($positions as $title => $position) {
        $created[$title] = Chapter::query()->create(['title' => $title, 'position' => $position]);
    }

    return $created;
}

/**
 * @param  list<Chapter|int>  $records
 */
function reorderChapters(array $records): TestResponse
{
    return postJson(route('admin.api.reorder', 'chapters'), ['ids' => array_map(fn (Chapter|int $record): int => $record instanceof Chapter ? $record->getKey() : $record, $records)]);
}

/**
 * @return list<string>
 */
function chapterOrder(): array
{
    return collect(getJson(route('admin.api.records.index', 'chapters'))->assertOk()->json('data'))->pluck('title')->all();
}

function positionsByTitle(): array
{
    return Chapter::query()->orderBy('id')->pluck('position', 'title')->all();
}

it('lists records in their order, unnumbered ones last, unless sorted otherwise', function () {
    chapters(['Beta' => 2, 'Loose' => null, 'Alpha' => 1, 'Gamma' => 3]);

    expect(chapterOrder())->toBe(['Alpha', 'Beta', 'Gamma', 'Loose']);

    $sorted = collect(getJson(route('admin.api.records.index', ['chapters', 'sort' => 'title', 'direction' => 'desc']))->json('data'))->pluck('title')->all();

    expect($sorted)->toBe(['Loose', 'Gamma', 'Beta', 'Alpha']);
});

it('says in the definition whether the admin may reorder', function () {
    getJson(route('admin.api.resources.show', 'chapters'))->assertJsonPath('data.reorder', true);

    ChapterResource::$reorder = Reorder::make()->canRun(fn (User $user): bool => false);
    getJson(route('admin.api.resources.show', 'chapters'))->assertJsonPath('data.reorder', false);

    configureHostApplication();
    getJson(route('admin.api.resources.show', 'posts'))->assertJsonPath('data.reorder', false);
});

it('hands the sent records their own positions in the new order, leaving other records alone', function () {
    $chapters = chapters(['One' => 1, 'Two' => 2, 'Three' => 3, 'Four' => 4, 'Five' => 5]);

    reorderChapters([$chapters['Four'], $chapters['Two'], $chapters['Three']])->assertNoContent();

    expect(positionsByTitle())->toBe(['One' => 1, 'Two' => 3, 'Three' => 4, 'Four' => 2, 'Five' => 5])
        ->and(chapterOrder())->toBe(['One', 'Four', 'Two', 'Three', 'Five']);
});

it('moves a record to the start of the next page, or the end of the previous one', function () {
    $chapters = chapters(['One' => 10, 'Two' => 20, 'Three' => 30, 'Four' => 40, 'Five' => 50]);

    // Pages of two: One and Two, then Three and Four. One goes after Three, the first record of the next page.
    reorderChapters([$chapters['Two'], $chapters['Three'], $chapters['One']])->assertNoContent();

    expect(chapterOrder())->toBe(['Two', 'Three', 'One', 'Four', 'Five']);

    // Four goes before One, the last record of the previous page.
    reorderChapters([$chapters['Four'], $chapters['One']])->assertNoContent();

    expect(chapterOrder())->toBe(['Two', 'Three', 'Four', 'One', 'Five'])
        ->and(positionsByTitle())->toBe(['One' => 40, 'Two' => 10, 'Three' => 20, 'Four' => 30, 'Five' => 50]);
});

it('takes a full page of the largest size plus the neighbouring record', function () {
    $chapters = array_values(chapters(array_combine(array_map(fn (int $number): string => "Chapter {$number}", range(1, 101)), range(1, 101))));

    reorderChapters([...array_slice($chapters, 1), $chapters[0]])->assertNoContent();

    expect($chapters[0]->refresh()->position)->toBe(101);
});

it('numbers the records in their current order first, when some have no position or share one', function () {
    $chapters = chapters(['One' => 1, 'Two' => 1, 'Three' => null, 'Four' => null]);

    reorderChapters([$chapters['Four'], $chapters['Three']])->assertNoContent();

    expect(positionsByTitle())->toBe(['One' => 1, 'Two' => 2, 'Three' => 4, 'Four' => 3]);
});

it('puts new records last', function () {
    chapters(['One' => 4, 'Hidden' => 9]);
    Chapter::query()->where('title', 'Hidden')->update(['is_hidden' => true]);

    postJson(route('admin.api.records.store', 'chapters'), ['title' => 'New'])->assertCreated();

    expect(Chapter::query()->firstWhere('title', 'New')->position)->toBe(5);
});

it('records each move in the history', function () {
    $chapters = chapters(['One' => 1, 'Two' => 2, 'Three' => 3]);

    reorderChapters([$chapters['Three'], $chapters['Two'], $chapters['One']])->assertNoContent();

    $entries = AdminAuditLog::query()->orderBy('id')->get();

    expect($entries->pluck('event')->all())->toBe(['reordered', 'reordered'])
        ->and($entries->pluck('meta')->all())->toBe([
            ['position' => ['from' => 3, 'to' => 1]],
            ['position' => ['from' => 1, 'to' => 3]],
        ]);
});

it('refuses keys that are not records of the list, and writes nothing', function (Closure $ids, string $error = 'ids') {
    $chapters = chapters(['One' => 1, 'Two' => 2, 'Hidden' => 3]);
    $chapters['Hidden']->update(['is_hidden' => true]);

    postJson(route('admin.api.reorder', 'chapters'), ['ids' => $ids($chapters)])->assertUnprocessable()->assertJsonValidationErrors($error);

    expect(positionsByTitle())->toBe(['One' => 1, 'Two' => 2, 'Hidden' => 3]);
})->with([
    'outside the query' => [fn (array $chapters) => [$chapters['Two']->getKey(), $chapters['Hidden']->getKey()]],
    'missing' => [fn (array $chapters) => [$chapters['Two']->getKey(), 999]],
    'repeated' => [fn (array $chapters) => [$chapters['Two']->getKey(), $chapters['Two']->getKey()], 'ids.1'],
    'only one' => [fn (array $chapters) => [$chapters['Two']->getKey()]],
    'not a list' => [fn (array $chapters) => ['a' => $chapters['Two']->getKey(), 'b' => $chapters['One']->getKey()]],
    'none' => [fn () => []],
    'more than a page and one record' => [fn () => range(1, 102)],
]);

it('needs the update ability on every record that moves, and writes nothing without it', function () {
    $chapters = chapters(['One' => 1, 'Pinned' => 2, 'Three' => 3]);

    reorderChapters([$chapters['Three'], $chapters['Pinned'], $chapters['One']])->assertNoContent();
    expect(positionsByTitle())->toBe(['One' => 3, 'Pinned' => 2, 'Three' => 1]);

    reorderChapters([$chapters['Pinned'], $chapters['Three'], $chapters['One']])->assertForbidden();
    expect(positionsByTitle())->toBe(['One' => 3, 'Pinned' => 2, 'Three' => 1])
        ->and(AdminAuditLog::query()->count())->toBe(2);
});

it('refuses admins who may not reorder', function (string $user, int $status) {
    $chapters = chapters(['One' => 1, 'Two' => 2]);
    actingAs(User::named($user), 'admin');

    reorderChapters([$chapters['Two'], $chapters['One']])->assertStatus($status);

    expect(positionsByTitle())->toBe(['One' => 1, 'Two' => 2]);
})->with([
    'read only' => ['viewer', 403],
    'outsider' => ['outsider', 403],
]);

it('refuses guests', function () {
    $chapters = chapters(['One' => 1, 'Two' => 2]);
    auth('admin')->logout();

    reorderChapters([$chapters['Two'], $chapters['One']])->assertUnauthorized();
});

it('has no reorder route for resources without reorder() or admins canRun() refuses', function () {
    $chapters = chapters(['One' => 1, 'Two' => 2]);

    postJson(route('admin.api.reorder', 'posts'), ['ids' => [1, 2]])->assertNotFound();

    ChapterResource::$reorder = Reorder::make()->canRun(fn (User $user): bool => false);
    reorderChapters([$chapters['Two'], $chapters['One']])->assertNotFound();

    expect(positionsByTitle())->toBe(['One' => 1, 'Two' => 2]);
});

it('orders records by another column', function () {
    ChapterResource::$reorder = Reorder::make('id');

    chapters(['One' => 9, 'Two' => 1]);

    expect(chapterOrder())->toBe(['One', 'Two']);
});

it('refuses a column name that is not plain', function () {
    Reorder::make('position; drop table chapters');
})->throws(InvalidArgumentException::class);
