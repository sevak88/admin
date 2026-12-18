<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Fields\FileManager;
use WebtopUs\Admin\Http\Controllers\Concerns\AuthorizesFieldWrites;
use WebtopUs\Admin\Resource;

/**
 * Browse and change a file manager field's library.
 *
 * Every request needs the ability of the field's form. Creating folders,
 * moving, copying and deleting also need the manageAdminFiles gate, because
 * library files are shared by every record that uses them.
 */
class FileLibraryController
{
    use AuthorizesFieldWrites;

    public function index(Request $request, Resource $adminResource, string $attribute): JsonResponse
    {
        [$field] = $this->authorizedField($request, $adminResource, $attribute);

        $validated = $request->validate([
            'directory' => ['nullable', 'string', 'max:1024'],
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $library = $field->library();
        $listing = $library->list($validated['directory'] ?? '', $validated['search'] ?? null, (int) ($validated['page'] ?? 1));

        return response()->json([
            'data' => $listing['items'],
            'meta' => [
                'root' => $library->root(),
                'directory' => $library->path($validated['directory'] ?? '') ?: $library->root(),
                'has_more' => $listing['has_more'],
                'can_manage' => Gate::allows('manageAdminFiles'),
            ],
        ]);
    }

    public function upload(Request $request, Resource $adminResource, string $attribute): JsonResponse
    {
        [$field, $context, $record] = $this->authorizedField($request, $adminResource, $attribute);

        $validated = $request->validate([
            'directory' => ['nullable', 'string', 'max:1024'],
            'file' => $field->uploadRules($context, $record),
        ], [], ['file' => $field->label]);

        /** @var UploadedFile $upload */
        $upload = $request->file('file');

        return response()->json(['data' => $field->library()->upload($upload, $validated['directory'] ?? '')], Response::HTTP_CREATED);
    }

    public function folder(Request $request, Resource $adminResource, string $attribute): JsonResponse
    {
        [$field] = $this->authorizedField($request, $adminResource, $attribute);

        Gate::authorize('manageAdminFiles');

        $validated = $request->validate([
            'directory' => ['nullable', 'string', 'max:1024'],
            'name' => ['required', 'string', 'max:100'],
        ]);

        return response()->json(['data' => $field->library()->createFolder($validated['directory'] ?? '', $validated['name'])], Response::HTTP_CREATED);
    }

    public function move(Request $request, Resource $adminResource, string $attribute): Response
    {
        [$field] = $this->authorizedField($request, $adminResource, $attribute);

        Gate::authorize('manageAdminFiles');

        $validated = $this->validateTransfer($request);

        $field->library()->move($validated['paths'], $validated['destination'] ?? '');

        return response()->noContent();
    }

    public function copy(Request $request, Resource $adminResource, string $attribute): Response
    {
        [$field] = $this->authorizedField($request, $adminResource, $attribute);

        Gate::authorize('manageAdminFiles');

        $validated = $this->validateTransfer($request);

        $field->library()->copy($validated['paths'], $validated['destination'] ?? '');

        return response()->noContent();
    }

    public function destroy(Request $request, Resource $adminResource, string $attribute): Response
    {
        [$field] = $this->authorizedField($request, $adminResource, $attribute);

        Gate::authorize('manageAdminFiles');

        /** @var array{paths: array<int, string>} $validated */
        $validated = $request->validate([
            'paths' => ['required', 'array', 'max:500'],
            'paths.*' => ['required', 'string', 'max:1024'],
        ]);

        $field->library()->delete($validated['paths']);

        return response()->noContent();
    }

    /**
     * @return array{0: FileManager, 1: FieldContext, 2: Model|null}
     */
    private function authorizedField(Request $request, Resource $adminResource, string $attribute): array
    {
        $field = $adminResource->field($attribute);

        abort_unless($field instanceof FileManager, 404);

        [$context, $record] = $this->authorizeFieldWrite($request, $adminResource, $field);

        return [$field, $context, $record];
    }

    /**
     * @return array{paths: array<int, string>, destination?: string|null}
     */
    private function validateTransfer(Request $request): array
    {
        /** @var array{paths: array<int, string>, destination?: string|null} */
        return $request->validate([
            'paths' => ['required', 'array', 'max:500'],
            'paths.*' => ['required', 'string', 'max:1024'],
            'destination' => ['nullable', 'string', 'max:1024'],
        ]);
    }
}
