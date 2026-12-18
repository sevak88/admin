<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Fields\Media;
use WebtopUs\Admin\Support\RemoteFile;
use WebtopUs\Admin\Tests\Fixtures\Album;
use WebtopUs\Admin\Tests\Fixtures\AlbumResource;
use WebtopUs\Admin\Tests\Fixtures\OpenPolicy;
use WebtopUs\Admin\Tests\Fixtures\PlainMediaResource;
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

    Gate::policy(Album::class, OpenPolicy::class);
    Admin::resources([AlbumResource::class]);

    Storage::fake('albums');
    Storage::fake('public');
    config(['media-library.disk_name' => 'public']);

    actingAs(User::named('editor'), 'admin');
});

function pngBytes(): string
{
    $image = UploadedFile::fake()->image('photo.png', 40, 40);

    return (string) file_get_contents($image->getPathname());
}

function uploadAlbumFile(string $attribute, UploadedFile $file, ?Album $album = null): string
{
    return post(
        route('admin.api.fields.upload', ['albums', $attribute]),
        array_filter(['file' => $file, 'record' => $album === null ? null : (string) $album->getKey()]),
        ['Accept' => 'application/json'],
    )->assertCreated()->json('data.token');
}

function albumWithCover(): Album
{
    $album = Album::query()->create(['title' => 'Summer']);
    $album->addMedia(UploadedFile::fake()->image('old.png'))->toMediaCollection('cover');

    return $album->refresh();
}

it('adds an upload to the collection after the record is created', function () {
    $token = uploadAlbumFile('cover', UploadedFile::fake()->image('Beach Day.png'));

    $response = postJson(route('admin.api.records.store', 'albums'), [
        'title' => 'Summer',
        'cover' => ['token' => $token, 'name' => 'Beach Day.png'],
    ])->assertCreated();

    $media = Album::query()->sole()->getMedia('cover');

    expect($media)->toHaveCount(1)
        ->and($media->first()->file_name)->toBe('beach-day.png')
        ->and($media->first()->name)->toBe('Beach Day')
        ->and(Storage::disk('public')->exists($media->first()->getPathRelativeToRoot()))->toBeTrue()
        ->and(Storage::disk('albums')->allFiles('admin-tmp'))->toBe([]);

    $response->assertJsonPath('data.fields.cover.id', $media->first()->getKey())
        ->assertJsonPath('data.fields.cover.name', 'beach-day.png')
        ->assertJsonPath('data.fields.cover.mime_type', 'image/png');
});

it('previews the conversion once spatie has made it', function () {
    $album = albumWithCover();
    $media = $album->getFirstMedia('cover');

    $fields = getJson(route('admin.api.records.show', ['albums', $album]))->assertOk()->json('data.fields');

    expect($media->hasGeneratedConversion('thumb'))->toBeTrue()
        ->and($fields['cover']['url'])->toBe(Media::signedUrl($media))
        ->and($fields['cover']['preview_url'])->toBe(Media::signedUrl($media, 'thumb'))
        ->and($fields['booklet'])->toBeNull();
});

it('replaces the file of a single-file collection', function () {
    $album = albumWithCover();
    $old = $album->getFirstMedia('cover');
    $token = uploadAlbumFile('cover', UploadedFile::fake()->image('new.png'), $album);

    putJson(route('admin.api.records.update', ['albums', $album]), ['title' => 'Summer', 'cover' => ['token' => $token]])->assertOk();

    $media = $album->refresh()->getMedia('cover');

    expect($media)->toHaveCount(1)
        ->and($media->first()->file_name)->toBe('new.png')
        ->and(SpatieMedia::query()->find($old->getKey()))->toBeNull();
});

it('keeps only the new file when the collection allows several', function () {
    $album = Album::query()->create(['title' => 'Summer']);
    $album->addMedia(UploadedFile::fake()->create('first.pdf', 5, 'application/pdf'))->toMediaCollection('booklet');
    $token = uploadAlbumFile('booklet', UploadedFile::fake()->create('second.pdf', 5, 'application/pdf'), $album);

    putJson(route('admin.api.records.update', ['albums', $album]), ['title' => 'Summer', 'booklet' => ['token' => $token]])->assertOk();

    expect($album->refresh()->getMedia('booklet')->pluck('file_name')->all())->toBe(['second.pdf']);
});

it('keeps the file when the form sends it back unchanged', function () {
    $album = albumWithCover();
    $stored = getJson(route('admin.api.records.edit', ['albums', $album]))->json('data.fields.cover');

    putJson(route('admin.api.records.update', ['albums', $album]), ['title' => 'Renamed', 'cover' => $stored])->assertOk();

    expect($album->refresh()->getFirstMedia('cover')->getKey())->toBe($stored['id']);
});

it('clears the collection when the file is removed', function () {
    $album = albumWithCover();

    putJson(route('admin.api.records.update', ['albums', $album]), ['title' => 'Summer', 'cover' => null])->assertOk()
        ->assertJsonPath('data.fields.cover', null);

    expect($album->refresh()->getMedia('cover'))->toBeEmpty()
        ->and(SpatieMedia::query()->count())->toBe(0);
});

it('refuses media that is not the stored file', function () {
    $album = albumWithCover();
    $other = albumWithCover();

    putJson(route('admin.api.records.update', ['albums', $album]), [
        'title' => 'Summer',
        'cover' => ['id' => $other->getFirstMedia('cover')->getKey()],
    ])->assertUnprocessable()->assertJsonValidationErrors(['cover']);
});

it('refuses a token uploaded for another field or another record', function () {
    $album = albumWithCover();
    $bookletToken = uploadAlbumFile('booklet', UploadedFile::fake()->image('a.png'), $album);
    $newRecordToken = uploadAlbumFile('cover', UploadedFile::fake()->image('b.png'));

    putJson(route('admin.api.records.update', ['albums', $album]), ['title' => 'Summer', 'cover' => ['token' => $bookletToken]])
        ->assertUnprocessable()->assertJsonValidationErrors(['cover']);

    putJson(route('admin.api.records.update', ['albums', $album]), ['title' => 'Summer', 'cover' => ['token' => $newRecordToken]])
        ->assertUnprocessable()->assertJsonValidationErrors(['cover']);
});

it('refuses uploads the collection would not accept', function () {
    post(route('admin.api.fields.upload', ['albums', 'cover']), ['file' => UploadedFile::fake()->image('animated.gif')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);

    post(route('admin.api.fields.upload', ['albums', 'cover']), ['file' => UploadedFile::fake()->create('notes.pdf', 5, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);

    post(route('admin.api.fields.upload', ['albums', 'booklet']), ['file' => UploadedFile::fake()->create('page.html', 1, 'text/html')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);
});

it('sends the accepted types, preview and url option in the definition', function () {
    $fields = collect(getJson(route('admin.api.resources.show', 'albums'))->assertOk()->json('data.fields'))->keyBy('attribute');

    expect($fields['cover']['component'])->toBe('media')
        ->and($fields['cover']['meta'])->toBe(['accept' => 'image/jpeg,image/png', 'image' => true, 'from_url' => true])
        ->and($fields['booklet']['meta'])->toBe(['accept' => null, 'image' => false, 'from_url' => false]);
});

it('shows media on the list without one query per row', function () {
    $countListQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        getJson(route('admin.api.records.index', 'albums'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    albumWithCover();
    $queriesForOne = $countListQueries();

    albumWithCover();
    albumWithCover();

    expect($countListQueries())->toBe($queriesForOne)
        ->and(getJson(route('admin.api.records.index', 'albums'))->json('data.2.fields.cover.name'))->toBe('old.png');
});

it('leaves media to spatie when a record is deleted, which keeps it for a soft delete', function () {
    $album = albumWithCover();

    deleteJson(route('admin.api.records.destroy', ['albums', $album]))->assertNoContent();

    expect(SpatieMedia::query()->count())->toBe(1);

    $album->forceDelete();

    expect(SpatieMedia::query()->count())->toBe(0);
});

it('refuses a media field on a model without the media library', function () {
    (new PlainMediaResource)->flatFields();
})->throws(LogicException::class, 'must implement');

describe('the media route', function () {
    it('serves a signed file and its conversion inline', function () {
        $media = albumWithCover()->getFirstMedia('cover');

        get(Media::signedUrl($media))->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=old.png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        get(Media::signedUrl($media, 'thumb'))->assertOk();
    });

    it('refuses unsigned and altered addresses', function () {
        $media = albumWithCover()->getFirstMedia('cover');
        $url = Media::signedUrl($media);

        get(route('admin.api.media.show', $media, absolute: false))->assertForbidden();
        get(str_replace('media/'.$media->getKey(), 'media/'.($media->getKey() + 1), $url))->assertForbidden();
    });

    it('returns 404 for a conversion that was never made', function () {
        $album = Album::query()->create(['title' => 'Summer']);
        $media = $album->addMedia(UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'))->toMediaCollection('booklet');

        get(Media::signedUrl($media, 'thumb'))->assertNotFound();
    });

    it('needs an admin login', function () {
        $url = Media::signedUrl(albumWithCover()->getFirstMedia('cover'));

        auth('admin')->logout();

        getJson($url)->assertUnauthorized();
    });
});

describe('downloads from a URL', function () {
    it('downloads a public file and returns a token the form can save', function () {
        Http::fake(['https://93.184.216.34/images/beach.png' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png'])]);

        $response = postJson(route('admin.api.fields.upload', ['albums', 'cover']), ['url' => 'https://93.184.216.34/images/beach.png'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'beach.png');

        postJson(route('admin.api.records.store', 'albums'), [
            'title' => 'Summer',
            'cover' => ['token' => $response->json('data.token')],
        ])->assertCreated();

        expect(Album::query()->sole()->getFirstMedia('cover')->file_name)->toBe('beach.png')
            ->and(Storage::disk('albums')->allFiles('admin-tmp'))->toBe([]);
    });

    it('names a file without an extension from its type', function () {
        Http::fake(['https://93.184.216.34/photo' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png; charset=binary'])]);

        postJson(route('admin.api.fields.upload', ['albums', 'cover']), ['url' => 'https://93.184.216.34/photo'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'photo.png');
    });

    it('refuses addresses inside the network', function (string $url) {
        Http::fake();

        postJson(route('admin.api.fields.upload', ['albums', 'cover']), ['url' => $url])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url' => __('admin::ui.remote_file_blocked')]);

        Http::assertNothingSent();
    })->with([
        'loopback' => 'http://127.0.0.1/a.png',
        'localhost' => 'http://localhost/a.png',
        'private network' => 'http://10.0.0.5/a.png',
        'cloud metadata' => 'http://169.254.169.254/latest/meta-data',
        'IPv6 loopback' => 'http://[::1]/a.png',
        'other port' => 'http://93.184.216.34:8080/a.png',
        'credentials' => 'https://user:secret@93.184.216.34/a.png',
    ]);

    it('refuses schemes other than http and https', function () {
        Http::fake();

        postJson(route('admin.api.fields.upload', ['albums', 'cover']), ['url' => 'ftp://93.184.216.34/a.png'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url']);

        Http::assertNothingSent();
    });

    it('checks every redirect target', function () {
        Http::fake([
            'https://93.184.216.34/a.png' => Http::response('', 302, ['Location' => 'http://127.0.0.1/internal.png']),
            '*' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png']),
        ]);

        postJson(route('admin.api.fields.upload', ['albums', 'cover']), ['url' => 'https://93.184.216.34/a.png'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url' => __('admin::ui.remote_file_blocked')]);

        Http::assertSentCount(1);
    });

    it('follows a redirect to another public address', function () {
        Http::fake([
            'https://93.184.216.34/a.png' => Http::response('', 301, ['Location' => '/images/b.png']),
            'https://93.184.216.34/images/b.png' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png']),
        ]);

        postJson(route('admin.api.fields.upload', ['albums', 'cover']), ['url' => 'https://93.184.216.34/a.png'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'b.png');
    });

    it('stops after too many redirects', function () {
        Http::fake(['*' => Http::response('', 302, ['Location' => 'https://93.184.216.34/again'])]);

        postJson(route('admin.api.fields.upload', ['albums', 'cover']), ['url' => 'https://93.184.216.34/start'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url' => __('admin::ui.remote_file_failed')]);

        Http::assertSentCount(RemoteFile::MAX_REDIRECTS + 1);
    });

    it('reports a failed download', function () {
        Http::fake(['*' => Http::response('Not found', 404)]);

        postJson(route('admin.api.fields.upload', ['albums', 'cover']), ['url' => 'https://93.184.216.34/missing.png'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url' => __('admin::ui.remote_file_failed')]);
    });

    it('refuses a file larger than the limit', function () {
        Http::fake(['*' => Http::response(str_repeat('a', RemoteFile::MAX_BYTES + 1), 200, ['Content-Type' => 'image/png'])]);

        postJson(route('admin.api.fields.upload', ['albums', 'cover']), ['url' => 'https://93.184.216.34/huge.png'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url' => __('admin::ui.remote_file_too_large', ['size' => 20])]);
    });

    it('checks the downloaded file with the field rules', function () {
        Http::fake(['*' => Http::response('%PDF-1.4 not an image', 200, ['Content-Type' => 'application/pdf'])]);

        postJson(route('admin.api.fields.upload', ['albums', 'cover']), ['url' => 'https://93.184.216.34/report.pdf'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url']);

        expect(Storage::disk('albums')->allFiles('admin-tmp'))->toBe([]);
    });

    it('ignores a url for a field without fromUrl()', function () {
        Http::fake();

        postJson(route('admin.api.fields.upload', ['albums', 'booklet']), ['url' => 'https://93.184.216.34/a.png'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        Http::assertNothingSent();
    });
});
