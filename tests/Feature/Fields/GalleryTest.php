<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\Gallery;
use WebtopUs\Admin\Tests\Fixtures\Document;
use WebtopUs\Admin\Tests\Fixtures\GalleryDocumentResource;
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
    Admin::resources([GalleryDocumentResource::class]);
    Storage::fake('documents');
    actingAs(User::named('editor'), 'admin');
});

function uploadToGallery(string $attribute, UploadedFile $file, ?Document $record = null): string
{
    return post(
        route('admin.api.fields.upload', ['gallery-documents', $attribute]),
        array_filter(['file' => $file, 'record' => $record === null ? null : (string) $record->getKey()]),
        ['Accept' => 'application/json'],
    )->assertCreated()->json('data.token');
}

/**
 * @param  list<string>  $photos
 */
function galleryDocument(array $photos = ['photos/a.jpg', 'photos/b.jpg', 'photos/c.jpg']): Document
{
    foreach ($photos as $path) {
        Storage::disk('documents')->put($path, 'image');
    }

    return Document::query()->create([
        'title' => 'Album',
        'photos' => array_map(fn (string $path): array => ['path' => $path, 'alt' => strtoupper(basename($path, '.jpg'))], $photos),
    ]);
}

it('saves several uploads in order with alt text, and moves them out of the temporary folder', function () {
    $first = uploadToGallery('photos', UploadedFile::fake()->image('Beach Day.jpg'));
    $second = uploadToGallery('photos', UploadedFile::fake()->image('Hills.png'));

    $response = postJson(route('admin.api.records.store', 'gallery-documents'), [
        'title' => 'Album',
        'photos' => [['token' => $second, 'alt' => 'Green hills'], ['token' => $first, 'alt' => null]],
    ])->assertCreated();

    $photos = $response->json('data.fields.photos');
    $stored = Document::query()->findOrFail($response->json('data.id'))->getAttribute('photos');

    expect($photos)->toHaveCount(2)
        ->and($photos[0]['path'])->toStartWith('photos/hills-')->toEndWith('.png')
        ->and($photos[0]['alt'])->toBe('Green hills')
        ->and($photos[0]['url'])->toContain('/admin/api/files')
        ->and($photos[1]['path'])->toStartWith('photos/beach-day-')
        ->and($photos[1]['alt'])->toBeNull()
        ->and($stored)->toBe([['path' => $photos[0]['path'], 'alt' => 'Green hills'], ['path' => $photos[1]['path'], 'alt' => null]])
        ->and(Storage::disk('documents')->files('admin-tmp'))->toBe([]);

    Storage::disk('documents')->assertExists([$photos[0]['path'], $photos[1]['path']]);
});

it('stores plain paths as JSON text without alt text', function () {
    $token = uploadToGallery('papers', UploadedFile::fake()->create('Notes.pdf', 10, 'application/pdf'));

    $response = postJson(route('admin.api.records.store', 'gallery-documents'), ['title' => 'Album', 'papers' => [['token' => $token]]])
        ->assertCreated()
        ->assertJsonPath('data.fields.papers.0.alt', null);

    $raw = Document::query()->findOrFail($response->json('data.id'))->getRawOriginal('papers');

    expect(json_decode($raw, true))->toBe([$response->json('data.fields.papers.0.path')]);
});

it('reorders, keeps and removes stored files on update', function () {
    $document = galleryDocument();

    putJson(route('admin.api.records.update', ['gallery-documents', $document]), [
        'title' => 'Album',
        'photos' => [['path' => 'photos/c.jpg', 'alt' => 'Last first'], ['path' => 'photos/a.jpg', 'alt' => 'A']],
    ])->assertOk();

    expect($document->refresh()->getAttribute('photos'))->toBe([
        ['path' => 'photos/c.jpg', 'alt' => 'Last first'],
        ['path' => 'photos/a.jpg', 'alt' => 'A'],
    ]);

    Storage::disk('documents')->assertExists(['photos/a.jpg', 'photos/c.jpg']);
    Storage::disk('documents')->assertMissing('photos/b.jpg');
});

it('saves an untouched gallery sent back exactly as the API returned it', function () {
    $document = galleryDocument();
    $fields = getJson(route('admin.api.records.edit', ['gallery-documents', $document]))->json('data.fields');

    putJson(route('admin.api.records.update', ['gallery-documents', $document]), $fields)->assertOk();

    expect($document->refresh()->getAttribute('photos'))->toHaveCount(3);
    Storage::disk('documents')->assertExists(['photos/a.jpg', 'photos/b.jpg', 'photos/c.jpg']);
});

it('adds an upload next to stored files on update', function () {
    $document = galleryDocument(['photos/a.jpg']);
    $token = uploadToGallery('photos', UploadedFile::fake()->image('New.jpg'), $document);

    putJson(route('admin.api.records.update', ['gallery-documents', $document]), [
        'title' => 'Album',
        'photos' => [['path' => 'photos/a.jpg', 'alt' => 'A'], ['token' => $token, 'alt' => 'New']],
    ])->assertOk()
        ->assertJsonPath('data.fields.photos.1.alt', 'New');

    Storage::disk('documents')->assertExists('photos/a.jpg');
});

it('clears the gallery and deletes every file', function () {
    $document = galleryDocument();

    putJson(route('admin.api.records.update', ['gallery-documents', $document]), ['title' => 'Album', 'photos' => null])->assertOk();

    expect($document->refresh()->getAttribute('photos'))->toBe([]);
    Storage::disk('documents')->assertMissing(['photos/a.jpg', 'photos/b.jpg', 'photos/c.jpg']);
});

it('refuses items it cannot accept', function (Closure $photos, string $errorKey) {
    $document = galleryDocument(['photos/a.jpg']);
    Storage::disk('documents')->put('photos/other.jpg', 'image');

    putJson(route('admin.api.records.update', ['gallery-documents', $document]), ['title' => 'Album', 'photos' => $photos($document)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errorKey);
})->with([
    'path the record does not have' => [fn (): array => [['path' => 'photos/other.jpg']], 'photos.0'],
    'token for another field' => [fn (Document $document): array => [['token' => uploadToGallery('papers', UploadedFile::fake()->create('a.pdf', 1, 'application/pdf'), $document)]], 'photos.0'],
    'token for a new record' => [fn (): array => [['token' => uploadToGallery('photos', UploadedFile::fake()->image('x.jpg'))]], 'photos.0'],
    'broken token' => [fn (): array => [['token' => 'not-a-token']], 'photos.0'],
    'the same file twice' => [fn (): array => [['path' => 'photos/a.jpg'], ['path' => 'photos/a.jpg']], 'photos'],
    'an unknown key' => [fn (): array => [['path' => 'photos/a.jpg', 'caption' => 'Hi']], 'photos.0'],
    'alt text that is too long' => [fn (): array => [['path' => 'photos/a.jpg', 'alt' => str_repeat('a', 256)]], 'photos.0.alt'],
    'more than the maximum' => [fn (Document $document): array => array_map(fn (int $index): array => ['token' => uploadToGallery('photos', UploadedFile::fake()->image("{$index}.jpg"), $document)], range(1, 4)), 'photos'],
    'not a list' => [fn (): array => ['first' => ['path' => 'photos/a.jpg']], 'photos'],
]);

it('only accepts images unless the gallery takes files, and checks the host file rules', function (string $attribute, UploadedFile $file) {
    post(route('admin.api.fields.upload', ['gallery-documents', $attribute]), ['file' => $file], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
})->with([
    'pdf in a photo gallery' => ['photos', UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')],
    'image larger than the host rule' => ['photos', UploadedFile::fake()->image('big.jpg')->size(200)],
    'type the host rule refuses' => ['papers', UploadedFile::fake()->image('a.jpg')],
    'blocked extension' => ['papers', UploadedFile::fake()->create('page.html', 1, 'text/html')],
]);

it('reads plain stored paths, and drops items that are not files', function () {
    Storage::disk('documents')->put('photos/a.jpg', 'image');
    $document = Document::query()->create(['title' => 'Album', 'photos' => ['photos/a.jpg', 42, ['alt' => 'no path']]]);

    getJson(route('admin.api.records.show', ['gallery-documents', $document]))
        ->assertJsonCount(1, 'data.fields.photos')
        ->assertJsonPath('data.fields.photos.0.path', 'photos/a.jpg')
        ->assertJsonPath('data.fields.photos.0.alt', null);
});

it('keeps the files of a soft-deleted record, and deletes them all when force deleted', function () {
    $document = galleryDocument();

    deleteJson(route('admin.api.records.destroy', ['gallery-documents', $document]))->assertNoContent();

    Storage::disk('documents')->assertExists(['photos/a.jpg', 'photos/b.jpg', 'photos/c.jpg']);

    $document->forceDelete();
    Gallery::make('Photos')->disk('documents')->afterDelete($document);

    Storage::disk('documents')->assertMissing(['photos/a.jpg', 'photos/b.jpg', 'photos/c.jpg']);
});

it('describes the gallery to the frontend', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'gallery-documents'))->json('data.fields'))->keyBy('attribute');

    expect($fields['photos']['component'])->toBe('gallery')
        ->and($fields['photos']['meta'])->toMatchArray(['image' => true, 'accept' => 'image/*', 'alt_text' => true, 'min_files' => 0, 'max_files' => 3])
        ->and($fields['papers']['meta'])->toMatchArray(['image' => false, 'accept' => '.pdf,.txt', 'alt_text' => false])
        ->and($fields['photos']['sortable'])->toBeFalse();
});

it('makes the gallery required with a minimum', function () {
    $field = Gallery::make('Photos')->minFiles(1);

    expect($field->isRequiredOn(FieldContext::Create))->toBeTrue();
});

it('refuses file limits that cannot be met', function (Closure $configure) {
    $configure(Gallery::make('Photos'));
})->with([
    'negative minimum' => [fn (Gallery $gallery) => $gallery->minFiles(-1)],
    'zero maximum' => [fn (Gallery $gallery) => $gallery->maxFiles(0)],
    'maximum below the minimum' => [fn (Gallery $gallery) => $gallery->minFiles(3)->maxFiles(2)],
])->throws(InvalidArgumentException::class);
