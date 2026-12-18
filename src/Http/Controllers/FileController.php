<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use WebtopUs\Admin\Fields\File;

class FileController
{
    /**
     * Serve a stored file through the admin, so files on private disks can be viewed.
     *
     * File fields sign each URL, so a request can only reach a path a field returned.
     */
    public function __invoke(Request $request): StreamedResponse
    {
        abort_unless($request->hasValidRelativeSignature(), 403);

        $disk = $request->query('disk');
        $path = $request->query('path');

        abort_unless(is_string($disk) && is_string($path), 404);

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($disk);

        abort_unless($storage->exists($path), 404);

        $isInline = in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), File::IMAGE_EXTENSIONS, true);

        return $storage->response($path, basename($path), [
            'Cache-Control' => 'private, max-age=3600',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ], $isInline ? 'inline' : 'attachment');
    }
}
