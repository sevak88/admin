<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use LogicException;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\MediaCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use WeakMap;
use WebtopUs\Admin\Resource as AdminResource;
use WebtopUs\Admin\Support\UploadToken;

/**
 * One file in a spatie/laravel-medialibrary collection, such as a featured image.
 *
 * Uploads and URL downloads use the upload route and tokens of every file field,
 * in a temporary folder on the field's disk.
 * Nothing is written to a column: after the record is saved, a new file is added
 * to the collection and older files in it are removed, and an empty value clears
 * it. Spatie stores the file, makes its conversions and deletes media with the
 * record. The package does not depend on spatie, so the model must use it.
 */
class Media extends UploadField
{
    /** @var WeakMap<Model, array<string, array{token: string}|null>>|null */
    private static ?WeakMap $pendingValues = null;

    private ?string $collection = null;

    private bool $acceptsOnlyImages = false;

    private bool $acceptsUrls = false;

    private ?string $previewConversion = null;

    /** @var list<string> */
    private array $collectionMimeTypes = [];

    public function component(): string
    {
        return 'media';
    }

    /**
     * Set the media collection. The attribute name is used otherwise.
     */
    public function collection(string $collection): static
    {
        $this->collection = $collection;

        return $this;
    }

    /**
     * Accept only images, and show a preview.
     */
    public function images(bool $acceptsOnlyImages = true): static
    {
        $this->acceptsOnlyImages = $acceptsOnlyImages;

        return $this;
    }

    /**
     * Also offer to download the file from a URL, which the server fetches and checks like an upload.
     */
    public function fromUrl(bool $acceptsUrls = true): static
    {
        $this->acceptsUrls = $acceptsUrls;

        return $this;
    }

    /**
     * Show this conversion, such as thumb, in lists and on forms once spatie has made it.
     */
    public function preview(string $conversion): static
    {
        $this->previewConversion = $conversion;

        return $this;
    }

    public function collectionName(): string
    {
        return $this->collection ?? $this->attribute;
    }

    public function acceptsUrls(): bool
    {
        return $this->acceptsUrls;
    }

    /**
     * Learn the collection's accepted types, and refuse a model that does not use the media library.
     *
     * @throws LogicException When the model does not implement spatie's HasMedia.
     */
    public function forResource(AdminResource $resource): static
    {
        $model = $resource::newModel();

        if (! $model instanceof HasMedia) {
            throw new LogicException("[{$resource::model()}] must implement ".HasMedia::class." to use the media field [{$this->attribute}].");
        }

        $collection = $model->getMediaCollection($this->collectionName());
        $this->collectionMimeTypes = $collection instanceof MediaCollection ? array_values($collection->acceptsMimeTypes) : [];

        return $this;
    }

    public function relationship(): string
    {
        return 'media';
    }

    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    public function meta(): array
    {
        return [
            'accept' => $this->accept() ?? ($this->collectionMimeTypes !== [] ? implode(',', $this->collectionMimeTypes) : ($this->acceptsOnlyImages ? 'image/*' : null)),
            'image' => $this->acceptsOnlyImages,
            'from_url' => $this->acceptsUrls,
        ];
    }

    /**
     * The form submits null to remove the file, a new upload's token, or the stored file unchanged.
     *
     * The host's file rules were already checked on upload, so only required applies here.
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        $isRequired = in_array('required', $this->rulesFor($context, $record), true);

        return [
            $this->attribute => [
                $isRequired ? 'required' : 'nullable',
                'array',
                function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (! $this->isAcceptedValue($value, $record)) {
                        $fail(__('validation.uploaded'));
                    }
                },
            ],
        ];
    }

    /**
     * Get the collection's file, with signed admin URLs for the file and its preview.
     *
     * @return array{id: int|string, name: string, size: int, mime_type: string|null, url: string, preview_url: string}|null
     */
    public function resolve(Model $record): ?array
    {
        $media = $this->storedMedia($record);

        if ($media === null) {
            return null;
        }

        $url = self::signedUrl($media);
        $previewConversion = $this->previewConversion;

        return [
            'id' => $media->getKey(),
            'name' => (string) $media->getAttribute('file_name'),
            'size' => (int) $media->getAttribute('size'),
            'mime_type' => $media->getAttribute('mime_type'),
            'url' => $url,
            'preview_url' => $previewConversion !== null && $media->hasGeneratedConversion($previewConversion)
                ? self::signedUrl($media, $previewConversion)
                : $url,
        ];
    }

    /**
     * Keep a new upload or a removal until the record is saved, because media needs a saved record.
     */
    public function fill(Model $record, mixed $value): void
    {
        $isUpload = is_array($value) && is_string($value['token'] ?? null);

        if ($value !== null && ! $isUpload) {
            return;
        }

        $pending = self::pendingValues()[$record] ?? [];
        $pending[$this->attribute] = $isUpload ? ['token' => $value['token']] : null;
        self::pendingValues()[$record] = $pending;
    }

    /**
     * Add the new upload to the collection and remove older files, or clear the collection.
     */
    public function afterSave(Model $record): void
    {
        $pending = self::pendingValues()[$record] ?? [];

        if (! array_key_exists($this->attribute, $pending) || ! $record instanceof HasMedia) {
            return;
        }

        $value = $pending[$this->attribute];
        unset($pending[$this->attribute]);
        self::pendingValues()[$record] = $pending;

        if ($value === null) {
            $record->clearMediaCollection($this->collectionName());
            $record->unsetRelation('media');

            return;
        }

        $token = UploadToken::decode($value['token']);

        if ($token === null) {
            return;
        }

        $storage = Storage::disk($token->disk);
        $stream = $storage->readStream($token->path);
        $localPath = tempnam(sys_get_temp_dir(), 'admin-media-');

        if (! is_resource($stream) || $localPath === false || file_put_contents($localPath, $stream) === false) {
            abort(500, 'The upload could not be read.');
        }

        [$baseName, $extension] = $this->safeFileNameParts($token->name);

        $media = $record->addMedia($localPath)
            ->usingName(pathinfo($token->name, PATHINFO_FILENAME) ?: $baseName)
            ->usingFileName($extension === '' ? $baseName : "{$baseName}.{$extension}")
            ->toMediaCollection($this->collectionName());

        $record->clearMediaCollectionExcept($this->collectionName(), [$media]);
        $record->unsetRelation('media');
        $storage->delete($token->path);
    }

    /**
     * Spatie deletes a model's media with it, and keeps it when the model is only soft deleted.
     */
    public function afterDelete(Model $record): void {}

    /**
     * Uploads must be images with images(), and of a type the collection accepts, so spatie never refuses them on save.
     */
    protected function fileTypeRules(): array
    {
        return [
            ...($this->acceptsOnlyImages ? ['image'] : []),
            ...($this->collectionMimeTypes === [] ? [] : ['mimetypes:'.implode(',', $this->collectionMimeTypes)]),
        ];
    }

    /**
     * Sign a URL to the file, or one of its conversions, served through the admin.
     */
    public static function signedUrl(SpatieMedia $media, ?string $conversion = null): string
    {
        return URL::signedRoute('admin.api.media.show', array_filter([
            'media' => $media->getKey(),
            'conversion' => $conversion,
        ], fn (mixed $value): bool => $value !== null), absolute: false);
    }

    private function storedMedia(Model $record): ?SpatieMedia
    {
        if (! $record instanceof HasMedia) {
            return null;
        }

        $media = $record->getMedia($this->collectionName())->first();

        return $media instanceof SpatieMedia ? $media : null;
    }

    private function isAcceptedValue(mixed $value, ?Model $record): bool
    {
        if ($value === null) {
            return true;
        }

        if (! is_array($value)) {
            return false;
        }

        if (is_string($value['token'] ?? null)) {
            $resource = request()->route('adminResource');
            $token = UploadToken::decode($value['token']);

            return $resource instanceof AdminResource
                && $token !== null
                && $token->isFor($resource, $this, $record, self::currentUserKey())
                && $this->storage()->exists($token->path);
        }

        $stored = $record === null ? null : $this->storedMedia($record);

        return $stored !== null
            && array_key_exists('id', $value)
            && (string) $value['id'] === (string) $stored->getKey();
    }

    /**
     * @return WeakMap<Model, array<string, array{token: string}|null>>
     */
    private static function pendingValues(): WeakMap
    {
        return self::$pendingValues ??= new WeakMap;
    }

    /**
     * Export the stored file's name.
     */
    public function exportValue(Model $record): ?string
    {
        $media = $this->storedMedia($record);

        return $media === null ? null : (string) $media->getAttribute('file_name');
    }
}
