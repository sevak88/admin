<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\Trash;
use WebtopUs\Admin\Support\UploadToken;

/**
 * Stores one uploaded file on a Laravel disk, and keeps its path in the attribute.
 *
 * Files are uploaded on their own first, into a temporary folder on the same
 * disk, and the form submits the returned token. The host's rules, such as
 * mimes:pdf or max:2048, are checked on that upload.
 */
class File extends UploadField
{
    public function component(): string
    {
        return 'file';
    }

    public function meta(): array
    {
        return [
            'accept' => $this->accept(),
            'image' => false,
        ];
    }

    /**
     * The form submits null, a new upload's token, or the stored file unchanged.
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
     * Get the stored file, with a signed admin URL that works on private disks too.
     *
     * @return array{path: string, name: string, url: string}|null
     */
    public function resolve(Model $record): ?array
    {
        $path = $this->storedPath($record);

        if ($path === null) {
            return null;
        }

        return [
            'path' => $path,
            'name' => basename($path),
            'url' => URL::signedRoute('admin.api.files.show', ['disk' => $this->diskName(), 'path' => $path], absolute: false),
        ];
    }

    /**
     * Move a new upload into place, or clear the attribute. An unchanged file is left alone.
     */
    public function fill(Model $record, mixed $value): void
    {
        if ($value === null) {
            $record->setAttribute($this->attribute, null);

            return;
        }

        if (! is_array($value) || ! is_string($value['token'] ?? null)) {
            return;
        }

        $token = UploadToken::decode($value['token']);

        if ($token === null) {
            return;
        }

        $path = ltrim($this->directoryName().'/'.$this->storedFileName($token->name), '/');

        $this->storage()->move($token->path, $path);

        $record->setAttribute($this->attribute, $path);
    }

    /**
     * Remove the previous file once a replacement or removal is saved.
     */
    public function afterSave(Model $record): void
    {
        if ($this->isKeepingFiles || ! $record->wasChanged($this->attribute)) {
            return;
        }

        $previous = $record->getPrevious()[$this->attribute] ?? null;

        if (is_string($previous) && $previous !== '') {
            $this->storage()->delete($previous);
        }
    }

    /**
     * Remove the file with its record. A soft-deleted record keeps it, so it can be restored.
     */
    public function afterDelete(Model $record): void
    {
        if ($this->isKeepingFiles || Trash::isRestorable($record)) {
            return;
        }

        $path = $this->storedPath($record);

        if ($path !== null) {
            $this->storage()->delete($path);
        }
    }

    private function storedPath(Model $record): ?string
    {
        $path = $record->getAttribute($this->attribute);

        return is_string($path) && $path !== '' ? $path : null;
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

            return $resource instanceof Resource
                && $token !== null
                && $token->isFor($resource, $this, $record, self::currentUserKey())
                && $this->storage()->exists($token->path);
        }

        return $record !== null
            && is_string($value['path'] ?? null)
            && $value['path'] === $this->storedPath($record);
    }

    /**
     * Export the stored path on the field's disk.
     */
    public function exportValue(Model $record): ?string
    {
        return $this->storedPath($record);
    }
}
