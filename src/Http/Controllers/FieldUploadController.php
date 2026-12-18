<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use WebtopUs\Admin\Fields\FileManager;
use WebtopUs\Admin\Fields\Media;
use WebtopUs\Admin\Fields\UploadField;
use WebtopUs\Admin\Http\Controllers\Concerns\AuthorizesFieldWrites;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\RemoteFile;
use WebtopUs\Admin\Support\RemoteFileException;

class FieldUploadController
{
    use AuthorizesFieldWrites;

    /**
     * Store a file for a file field, before its form is saved.
     *
     * A media field with fromUrl() also takes a url, which is downloaded and
     * then checked by the same rules as an uploaded file.
     */
    public function __invoke(Request $request, Resource $adminResource, string $attribute): JsonResponse
    {
        $field = $adminResource->field($attribute);

        abort_unless($field instanceof UploadField && ! $field instanceof FileManager, 404);

        [$context, $record] = $this->authorizeFieldWrite($request, $adminResource, $field);

        $downloadField = $request->has('url') && $field instanceof Media && $field->acceptsUrls() ? $field : null;

        if ($downloadField !== null) {
            $upload = $this->download($request, $downloadField);
            $validator = Validator::make(['file' => $upload], ['file' => $field->uploadRules($context, $record)], [], ['file' => $field->label]);

            if ($validator->fails()) {
                @unlink($upload->getPathname());

                throw ValidationException::withMessages(['url' => $validator->errors()->get('file')]);
            }
        } else {
            $request->validate(['file' => $field->uploadRules($context, $record)], [], ['file' => $field->label]);

            /** @var UploadedFile $upload */
            $upload = $request->file('file');
        }

        $size = $upload->getSize();
        $token = $field->storeUpload($upload, $adminResource, $record);

        if ($downloadField !== null) {
            @unlink($upload->getPathname());
        }

        return response()->json([
            'data' => [
                'token' => $token->encode(),
                'name' => $token->name,
                'size' => $size,
            ],
        ], Response::HTTP_CREATED);
    }

    private function download(Request $request, Media $field): UploadedFile
    {
        $request->validate(['url' => ['required', 'string', 'max:2048', 'url:http,https']], [], ['url' => $field->label]);

        try {
            return RemoteFile::download($request->string('url')->toString());
        } catch (RemoteFileException $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }
    }
}
