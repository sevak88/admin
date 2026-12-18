<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\File;
use WebtopUs\Admin\Tests\Fixtures\Document;
use WebtopUs\Admin\Tests\Fixtures\DocumentResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    configureHostApplication();

    Gate::policy(Document::class, OpenPolicy::class);
    Admin::resources([DocumentResource::class]);

    Storage::fake('documents');

    $this->user = User::named('editor');
    actingAs($this->user, 'admin');
});

function uploadDocumentFile(string $attribute, UploadedFile $file, ?Document $record = null): string
{
    $response = post(
        route('admin.api.fields.upload', ['documents', $attribute]),
        array_filter(['file' => $file, 'record' => $record === null ? null : (string) $record->getKey()]),
        ['Accept' => 'application/json'],
    )->assertCreated();

    return $response->json('data.token');
}

function pdfUpload(string $name = 'Annual Report.pdf'): UploadedFile
{
    return UploadedFile::fake()->create($name, 10, 'application/pdf');
}

function createDocument(array $attributes = []): Document
{
    Storage::disk('documents')->put('attachments/old.pdf', 'old');

    return Document::query()->create(['title' => 'Report', 'attachment' => 'attachments/old.pdf', ...$attributes]);
}

it('stores an upload in the temporary folder and returns a token', function () {
    $response = post(route('admin.api.fields.upload', ['documents', 'attachment']), ['file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Annual Report.pdf');

    expect($response->json('data.token'))->toBeString()
        ->and(Storage::disk('documents')->allFiles('admin-tmp'))->toHaveCount(1);
});

it('moves an upload into the field directory when the record is created', function () {
    $token = uploadDocumentFile('attachment', pdfUpload());

    $response = postJson(route('admin.api.records.store', 'documents'), [
        'title' => 'Report',
        'attachment' => ['token' => $token, 'name' => 'Annual Report.pdf'],
    ])->assertCreated();

    $path = Document::query()->sole()->getAttribute('attachment');

    expect($path)->toMatch('#^attachments/annual-report-[a-z0-9]{8}\.pdf$#')
        ->and(Storage::disk('documents')->exists($path))->toBeTrue()
        ->and(Storage::disk('documents')->allFiles('admin-tmp'))->toBe([]);

    $response->assertJsonPath('data.fields.attachment.path', $path)
        ->assertJsonPath('data.fields.attachment.name', basename($path));

    expect($response->json('data.fields.attachment.url'))->toContain('signature=');
});

it('checks the host rules on upload', function (UploadedFile $file) {
    post(route('admin.api.fields.upload', ['documents', 'attachment']), ['file' => $file], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
})->with([
    'wrong type' => fn () => UploadedFile::fake()->image('photo.png'),
    'too large' => fn () => UploadedFile::fake()->create('big.pdf', 500, 'application/pdf'),
]);

it('refuses files a web server could run, whatever the host rules', function (string $name) {
    post(route('admin.api.fields.upload', ['documents', 'archive']), ['file' => UploadedFile::fake()->create($name, 1)], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
})->with(['shell.php', 'page.html', 'drawing.svg', 'shell.PHTML']);

it('only accepts images on an image field', function () {
    post(route('admin.api.fields.upload', ['documents', 'cover']), ['file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    post(route('admin.api.fields.upload', ['documents', 'cover']), ['file' => UploadedFile::fake()->image('cover.png')], ['Accept' => 'application/json'])
        ->assertCreated();
});

it('sends the accept list and image flag to the frontend', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'documents'))->json('data.fields'))->keyBy('attribute');

    expect($fields['attachment']['component'])->toBe('file')
        ->and($fields['attachment']['meta'])->toBe(['accept' => '.pdf,.txt', 'image' => false])
        ->and($fields['cover']['meta'])->toBe(['accept' => 'image/*', 'image' => true]);
});

it('requires a file when the host rules require one', function () {
    postJson(route('admin.api.records.store', 'documents'), ['title' => 'Report', 'attachment' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attachment');
});

it('refuses a path the server did not store', function () {
    $record = createDocument();

    putJson(route('admin.api.records.update', ['documents', $record]), [
        'title' => 'Report',
        'attachment' => ['path' => '../.env'],
    ])->assertUnprocessable()->assertJsonValidationErrors('attachment');

    putJson(route('admin.api.records.update', ['documents', $record]), [
        'title' => 'Report',
        'attachment' => ['token' => 'forged'],
    ])->assertUnprocessable()->assertJsonValidationErrors('attachment');
});

it('refuses a token issued for another field, record or user', function (Closure $tamper) {
    $record = createDocument();
    $token = uploadDocumentFile('archive', pdfUpload(), $record);

    [$attribute, $target] = $tamper($record);

    putJson(route('admin.api.records.update', ['documents', $target]), [
        'title' => 'Report',
        'attachment' => ['path' => 'attachments/old.pdf'],
        $attribute => ['token' => $token],
    ])->assertUnprocessable()->assertJsonValidationErrors($attribute);
})->with([
    'another field' => fn (Document $record): array => ['cover', $record],
    'another record' => fn (Document $record): array => ['archive', createDocument(['title' => 'Other'])],
    'another user' => function (Document $record): array {
        actingAs(User::named('other-editor'), 'admin');

        return ['archive', $record];
    },
]);

it('refuses a token from the create form on an existing record', function () {
    $record = createDocument();
    $token = uploadDocumentFile('archive', pdfUpload());

    putJson(route('admin.api.records.update', ['documents', $record]), [
        'title' => 'Report',
        'attachment' => ['path' => 'attachments/old.pdf'],
        'archive' => ['token' => $token],
    ])->assertUnprocessable()->assertJsonValidationErrors('archive');
});

it('keeps the stored file when the form sends it back unchanged', function () {
    $record = createDocument();

    $value = getJson(route('admin.api.records.edit', ['documents', $record]))->json('data.fields.attachment');

    putJson(route('admin.api.records.update', ['documents', $record]), ['title' => 'Renamed', 'attachment' => $value])
        ->assertOk()
        ->assertJsonPath('data.fields.attachment.path', 'attachments/old.pdf');

    expect(Storage::disk('documents')->exists('attachments/old.pdf'))->toBeTrue();
});

it('deletes the previous file when it is replaced', function () {
    $record = createDocument();
    $token = uploadDocumentFile('attachment', pdfUpload('new.pdf'), $record);

    putJson(route('admin.api.records.update', ['documents', $record]), ['title' => 'Report', 'attachment' => ['token' => $token]])
        ->assertOk();

    expect(Storage::disk('documents')->exists('attachments/old.pdf'))->toBeFalse()
        ->and(Storage::disk('documents')->exists($record->refresh()->getAttribute('attachment')))->toBeTrue();
});

it('deletes the file when it is removed', function () {
    Storage::disk('documents')->put('covers/old.png', 'old');
    $record = createDocument(['cover' => 'covers/old.png']);

    putJson(route('admin.api.records.update', ['documents', $record]), [
        'title' => 'Report',
        'attachment' => ['path' => 'attachments/old.pdf'],
        'cover' => null,
    ])->assertOk()->assertJsonPath('data.fields.cover', null);

    expect(Storage::disk('documents')->exists('covers/old.png'))->toBeFalse();
});

it('keeps replaced files when the field keeps files', function () {
    Storage::disk('documents')->put('archive/old.zip', 'old');
    $record = createDocument(['archive' => 'archive/old.zip']);
    $token = uploadDocumentFile('archive', pdfUpload(), $record);

    putJson(route('admin.api.records.update', ['documents', $record]), [
        'title' => 'Report',
        'attachment' => ['path' => 'attachments/old.pdf'],
        'archive' => ['token' => $token],
    ])->assertOk();

    expect(Storage::disk('documents')->exists('archive/old.zip'))->toBeTrue();
});

it('keeps the file of a soft-deleted record, and removes it when force deleted', function () {
    $record = createDocument();

    deleteJson(route('admin.api.records.destroy', ['documents', $record]))->assertNoContent();

    expect(Storage::disk('documents')->exists('attachments/old.pdf'))->toBeTrue();

    $record->forceDelete();
    File::make('Attachment')->disk('documents')->afterDelete($record);

    expect(Storage::disk('documents')->exists('attachments/old.pdf'))->toBeFalse();
});

it('refuses uploads for unknown fields, out-of-scope records and guests', function () {
    post(route('admin.api.fields.upload', ['documents', 'title']), ['file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertNotFound();

    post(route('admin.api.fields.upload', ['documents', 'attachment']), ['file' => pdfUpload(), 'record' => '999'], ['Accept' => 'application/json'])
        ->assertNotFound();

    actingAs(User::named('outsider'), 'admin');

    post(route('admin.api.fields.upload', ['documents', 'attachment']), ['file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertForbidden();
});

it('refuses uploads from guests', function () {
    auth('admin')->logout();

    post(route('admin.api.fields.upload', ['documents', 'attachment']), ['file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertUnauthorized();
});

it('serves a stored file through its signed url', function () {
    Storage::disk('documents')->put('covers/photo.png', 'image');
    $record = createDocument(['cover' => 'covers/photo.png']);

    $fields = getJson(route('admin.api.records.show', ['documents', $record]))->json('data.fields');

    get($fields['attachment']['url'])
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload('old.pdf');

    $image = get($fields['cover']['url'])->assertOk();

    expect($image->headers->get('Content-Disposition'))->toStartWith('inline');
});

it('refuses file urls without a valid signature', function () {
    createDocument();

    get(route('admin.api.files.show', ['disk' => 'documents', 'path' => 'attachments/old.pdf']))->assertForbidden();
});
