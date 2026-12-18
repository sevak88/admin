<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;
use WebtopUs\Admin\Fields\UploadField;

class MediaController
{
    /**
     * Serve a media library file, or one of its conversions, through the admin.
     *
     * Media fields sign each URL, so a request can only reach media and a conversion a field returned.
     */
    public function __invoke(Request $request, string $media): StreamedResponse
    {
        abort_unless($request->hasValidRelativeSignature(), 403);

        $modelClass = config('media-library.media_model', Media::class);

        abort_unless(is_string($modelClass) && is_a($modelClass, Media::class, true), 404);

        /** @var Media|null $record */
        $record = $modelClass::query()->find($media);

        abort_unless($record instanceof Model, 404);

        $conversion = $request->query('conversion');
        $conversion = is_string($conversion) ? $conversion : '';

        abort_unless($conversion === '' || $record->hasGeneratedConversion($conversion), 404);

        $disk = $conversion === '' ? $record->disk : ($record->conversions_disk ?: $record->disk);
        $path = $record->getPathRelativeToRoot($conversion);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($disk);

        abort_unless($storage->exists($path), 404);

        $isInline = in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), UploadField::IMAGE_EXTENSIONS, true);

        return $storage->response($path, basename($path), [
            'Cache-Control' => 'private, max-age=3600',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ], $isInline ? 'inline' : 'attachment');
    }
}
