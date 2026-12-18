<?php

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Tests\Fixtures\Document;
use WebtopUs\Admin\Tests\Fixtures\DocumentResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();

    Gate::policy(Document::class, OpenPolicy::class);
    Admin::resources([DocumentResource::class]);

    Gate::define('manageAdminFiles', fn (User $user): bool => $user->isEditor());
    Storage::fake('documents');

    actingAs(User::named('editor'), 'admin');
});

function libraryRoute(string $name, string $attribute = 'brochure'): string
{
    return route("admin.api.fields.library.{$name}", ['documents', $attribute]);
}

function browseLibrary(array $query = [], string $attribute = 'brochure'): TestResponse
{
    return getJson(libraryRoute('index', $attribute).'?'.http_build_query($query));
}

function uploadToLibrary(UploadedFile $file, string $directory = 'media', string $attribute = 'brochure'): TestResponse
{
    return post(libraryRoute('upload', $attribute), ['file' => $file, 'directory' => $directory], ['Accept' => 'application/json']);
}

function libraryDisk(): Filesystem
{
    return Storage::disk('documents');
}

function createLibraryDocument(array $attributes = []): Document
{
    libraryDisk()->put('attachments/old.pdf', 'old');

    return Document::query()->create(['title' => 'Report', 'attachment' => 'attachments/old.pdf', ...$attributes]);
}

it('lists folders first, then files by name, without hidden files', function () {
    libraryDisk()->put('media/zebra.pdf', 'z');
    libraryDisk()->put('media/Apple.pdf', 'a');
    libraryDisk()->put('media/.hidden', 'h');
    libraryDisk()->makeDirectory('media/reports');
    libraryDisk()->put('outside.pdf', 'o');

    $response = browseLibrary()->assertOk()
        ->assertJsonPath('meta.root', 'media')
        ->assertJsonPath('meta.directory', 'media')
        ->assertJsonPath('meta.has_more', false)
        ->assertJsonPath('meta.can_manage', true);

    expect(array_column($response->json('data'), 'path'))->toBe(['media/reports', 'media/Apple.pdf', 'media/zebra.pdf'])
        ->and($response->json('data.1.size'))->toBe(1)
        ->and($response->json('data.1.url'))->toContain('signature=')
        ->and($response->json('data.1.pickable'))->toBeTrue();
});

it('lists an empty root before anything is stored', function () {
    browseLibrary()->assertOk()->assertJsonPath('data', []);
});

it('marks only images as pickable on an images-only field', function () {
    libraryDisk()->put('media/photo.png', 'p');
    libraryDisk()->put('media/guide.pdf', 'g');

    $items = collect(browseLibrary(attribute: 'hero')->json('data'))->keyBy('name');

    expect($items['photo.png']['pickable'])->toBeTrue()
        ->and($items['guide.pdf']['pickable'])->toBeFalse();
});

it('searches names in the current folder', function () {
    libraryDisk()->put('media/annual-report.pdf', 'a');
    libraryDisk()->put('media/brochure.pdf', 'b');

    expect(array_column(browseLibrary(['search' => 'REPORT'])->json('data'), 'name'))->toBe(['annual-report.pdf']);
});

it('pages large folders without a total', function () {
    foreach (range(1, 61) as $number) {
        libraryDisk()->put(sprintf('media/file-%02d.pdf', $number), 'x');
    }

    browseLibrary()->assertJsonCount(60, 'data')->assertJsonPath('meta.has_more', true);
    browseLibrary(['page' => 2])->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'file-61.pdf')->assertJsonPath('meta.has_more', false);
});

it('refuses folders outside the root', function (string $directory) {
    libraryDisk()->put('secret/keys.pdf', 'k');

    browseLibrary(['directory' => $directory])->assertUnprocessable()->assertJsonValidationErrors('directory');
})->with(['secret', 'media/../secret', '../secret', 'media/./reports', 'media/missing']);

it('uploads into a folder with a readable name, and never overwrites a file', function () {
    libraryDisk()->makeDirectory('media/reports');

    uploadToLibrary(UploadedFile::fake()->create('Annual Report.PDF', 10, 'application/pdf'), 'media/reports')
        ->assertCreated()
        ->assertJsonPath('data.path', 'media/reports/annual-report.pdf');

    uploadToLibrary(UploadedFile::fake()->create('Annual Report.pdf', 10, 'application/pdf'), 'media/reports')
        ->assertCreated()
        ->assertJsonPath('data.path', 'media/reports/annual-report-2.pdf');

    expect(libraryDisk()->allFiles('media/reports'))->toHaveCount(2);
});

it('checks the field rules and blocked types on upload', function (string $attribute, UploadedFile $file) {
    uploadToLibrary($file, attribute: $attribute)->assertUnprocessable()->assertJsonValidationErrors('file');
})->with([
    'wrong type' => ['brochure', fn () => UploadedFile::fake()->image('photo.png')],
    'too large' => ['brochure', fn () => UploadedFile::fake()->create('big.pdf', 500, 'application/pdf')],
    'not an image' => ['hero', fn () => UploadedFile::fake()->create('guide.pdf', 10, 'application/pdf')],
    'script' => ['hero', fn () => UploadedFile::fake()->create('shell.php', 1)],
]);

it('refuses uploads outside the root', function () {
    uploadToLibrary(UploadedFile::fake()->create('guide.pdf', 10, 'application/pdf'), '../attachments')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('directory');
});

it('creates folders', function () {
    postJson(libraryRoute('folders'), ['directory' => 'media', 'name' => 'Reports 2026'])
        ->assertCreated()
        ->assertJsonPath('data.path', 'media/Reports 2026');

    expect(libraryDisk()->directoryExists('media/Reports 2026'))->toBeTrue();

    postJson(libraryRoute('folders'), ['directory' => 'media', 'name' => 'Reports 2026'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

it('refuses unsafe folder names', function (string $name) {
    postJson(libraryRoute('folders'), ['directory' => 'media', 'name' => $name])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
})->with(['..', '.hidden', 'a/b', 'a\\b', 'what?']);

it('moves files and folders into another folder', function () {
    libraryDisk()->put('media/a.pdf', 'a');
    libraryDisk()->put('media/b.pdf', 'b');
    libraryDisk()->put('media/reports/2026/q1.pdf', 'q');
    libraryDisk()->put('media/archive/a.pdf', 'existing');

    postJson(libraryRoute('move'), ['paths' => ['media/a.pdf', 'media/b.pdf', 'media/reports'], 'destination' => 'media/archive'])
        ->assertNoContent();

    expect(libraryDisk()->allFiles('media'))->toEqualCanonicalizing([
        'media/archive/a.pdf',
        'media/archive/a-2.pdf',
        'media/archive/b.pdf',
        'media/archive/reports/2026/q1.pdf',
    ])->and(libraryDisk()->get('media/archive/a.pdf'))->toBe('existing')
        ->and(libraryDisk()->directoryExists('media/reports'))->toBeFalse();
});

it('leaves an item alone when it is moved into its own folder', function () {
    libraryDisk()->put('media/a.pdf', 'a');

    postJson(libraryRoute('move'), ['paths' => ['media/a.pdf'], 'destination' => 'media'])->assertNoContent();

    expect(libraryDisk()->allFiles('media'))->toBe(['media/a.pdf']);
});

it('copies files and folders, renaming copies in the same folder', function () {
    libraryDisk()->put('media/a.pdf', 'a');
    libraryDisk()->put('media/reports/q1.pdf', 'q');

    postJson(libraryRoute('copy'), ['paths' => ['media/a.pdf', 'media/reports'], 'destination' => 'media'])->assertNoContent();

    expect(libraryDisk()->allFiles('media'))->toEqualCanonicalizing([
        'media/a.pdf',
        'media/a-2.pdf',
        'media/reports/q1.pdf',
        'media/reports-2/q1.pdf',
    ]);
});

it('refuses moving or copying a folder into itself', function (string $action) {
    libraryDisk()->put('media/reports/q1.pdf', 'q');
    libraryDisk()->makeDirectory('media/reports/inner');

    postJson(libraryRoute($action), ['paths' => ['media/reports'], 'destination' => 'media/reports/inner'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('paths.0');

    expect(libraryDisk()->allFiles('media'))->toBe(['media/reports/q1.pdf']);
})->with(['move', 'copy']);

it('changes nothing when one of the paths is invalid', function (string $action, array $payload) {
    libraryDisk()->put('media/a.pdf', 'a');
    libraryDisk()->put('media/archive/keep.pdf', 'k');
    libraryDisk()->put('attachments/old.pdf', 'o');

    $request = $action === 'destroy' ? deleteJson(libraryRoute('destroy'), $payload) : postJson(libraryRoute($action), $payload);

    $request->assertUnprocessable();

    expect(libraryDisk()->allFiles())->toEqualCanonicalizing(['media/a.pdf', 'media/archive/keep.pdf', 'attachments/old.pdf']);
})->with([
    'move outside the root' => ['move', ['paths' => ['media/a.pdf', 'attachments/old.pdf'], 'destination' => 'media/archive']],
    'move to a folder outside the root' => ['move', ['paths' => ['media/a.pdf'], 'destination' => 'attachments']],
    'copy a missing file' => ['copy', ['paths' => ['media/a.pdf', 'media/missing.pdf'], 'destination' => 'media/archive']],
    'delete with a parent path' => ['destroy', ['paths' => ['media/a.pdf', 'media/../attachments/old.pdf']]],
    'delete the root' => ['destroy', ['paths' => ['media']]],
]);

it('deletes files and folders', function () {
    libraryDisk()->put('media/a.pdf', 'a');
    libraryDisk()->put('media/reports/q1.pdf', 'q');
    libraryDisk()->put('media/keep.pdf', 'k');

    deleteJson(libraryRoute('destroy'), ['paths' => ['media/a.pdf', 'media/reports']])->assertNoContent();

    expect(libraryDisk()->allFiles('media'))->toBe(['media/keep.pdf'])
        ->and(libraryDisk()->directoryExists('media/reports'))->toBeFalse();
});

it('needs the manageAdminFiles gate to change the library', function () {
    Gate::define('manageAdminFiles', fn (): bool => false);
    libraryDisk()->put('media/a.pdf', 'a');

    browseLibrary()->assertOk()->assertJsonPath('meta.can_manage', false);
    uploadToLibrary(UploadedFile::fake()->create('guide.pdf', 10, 'application/pdf'))->assertCreated();

    postJson(libraryRoute('folders'), ['directory' => 'media', 'name' => 'New'])->assertForbidden();
    postJson(libraryRoute('move'), ['paths' => ['media/a.pdf'], 'destination' => 'media'])->assertForbidden();
    postJson(libraryRoute('copy'), ['paths' => ['media/a.pdf'], 'destination' => 'media'])->assertForbidden();
    deleteJson(libraryRoute('destroy'), ['paths' => ['media/a.pdf']])->assertForbidden();

    expect(libraryDisk()->exists('media/a.pdf'))->toBeTrue();
});

it('refuses library requests for other fields, out-of-scope records, outsiders and guests', function () {
    getJson(route('admin.api.fields.library.index', ['documents', 'attachment']))->assertNotFound();
    browseLibrary(['record' => '999'])->assertNotFound();

    post(route('admin.api.fields.upload', ['documents', 'brochure']), ['file' => UploadedFile::fake()->create('guide.pdf', 10)], ['Accept' => 'application/json'])
        ->assertNotFound();

    actingAs(User::named('outsider'), 'admin');
    browseLibrary()->assertForbidden();

    auth('admin')->logout();
    browseLibrary()->assertUnauthorized();
});

it('saves a chosen library file on the record', function () {
    libraryDisk()->put('media/guide.pdf', 'g');
    $record = createLibraryDocument();

    putJson(route('admin.api.records.update', ['documents', $record]), [
        'title' => 'Report',
        'attachment' => ['path' => 'attachments/old.pdf'],
        'brochure' => ['path' => 'media/guide.pdf', 'name' => 'guide.pdf', 'url' => '/ignored'],
    ])->assertOk()
        ->assertJsonPath('data.fields.brochure.path', 'media/guide.pdf')
        ->assertJsonPath('data.fields.brochure.name', 'guide.pdf');

    expect($record->refresh()->getAttribute('brochure'))->toBe('media/guide.pdf');
});

it('refuses a value the field may not choose', function (string $attribute, string $path) {
    libraryDisk()->put('media/guide.pdf', 'g');
    libraryDisk()->put('media/page.html', 'h');
    $record = createLibraryDocument();

    putJson(route('admin.api.records.update', ['documents', $record]), [
        'title' => 'Report',
        'attachment' => ['path' => 'attachments/old.pdf'],
        $attribute => ['path' => $path],
    ])->assertUnprocessable()->assertJsonValidationErrors($attribute);
})->with([
    'outside the root' => ['brochure', 'attachments/old.pdf'],
    'parent path' => ['brochure', 'media/../attachments/old.pdf'],
    'missing file' => ['brochure', 'media/missing.pdf'],
    'the root folder' => ['brochure', 'media'],
    'blocked type' => ['brochure', 'media/page.html'],
    'not an image' => ['hero', 'media/guide.pdf'],
]);

it('never deletes library files when the value changes or the record is deleted', function () {
    libraryDisk()->put('media/one.pdf', '1');
    libraryDisk()->put('media/two.pdf', '2');
    $record = createLibraryDocument(['brochure' => 'media/one.pdf']);

    putJson(route('admin.api.records.update', ['documents', $record]), [
        'title' => 'Report',
        'attachment' => ['path' => 'attachments/old.pdf'],
        'brochure' => ['path' => 'media/two.pdf'],
    ])->assertOk();

    putJson(route('admin.api.records.update', ['documents', $record]), [
        'title' => 'Report',
        'attachment' => ['path' => 'attachments/old.pdf'],
        'brochure' => null,
    ])->assertOk()->assertJsonPath('data.fields.brochure', null);

    $record->forceFill(['brochure' => 'media/two.pdf'])->save();
    $record->forceDelete();
    (new DocumentResource)->field('brochure')?->afterDelete($record);

    expect(libraryDisk()->exists('media/one.pdf'))->toBeTrue()
        ->and(libraryDisk()->exists('media/two.pdf'))->toBeTrue();
});

it('sends the file manager definition to the frontend', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'documents'))->json('data.fields'))->keyBy('attribute');

    expect($fields['hero']['component'])->toBe('file-manager')
        ->and($fields['hero']['meta'])->toBe(['accept' => 'image/*', 'image' => true])
        ->and($fields['brochure']['meta'])->toBe(['accept' => '.pdf', 'image' => false]);
});
