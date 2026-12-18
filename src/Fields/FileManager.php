<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use WebtopUs\Admin\Support\FileLibrary;

/**
 * Picks one file from a shared folder on a Laravel disk, the file library.
 *
 * People browse the library, upload into it and, with the manageAdminFiles
 * gate, create folders and move, copy or delete files. The attribute holds
 * the chosen path. Files belong to the library, not the record, so they are
 * never deleted when a record changes.
 */
class FileManager extends File
{
    protected bool $isImagesOnly = false;

    public function component(): string
    {
        return 'file-manager';
    }

    /**
     * Set the library folder on the disk. People can never browse above it.
     */
    public function root(string $root): static
    {
        return $this->directory($root);
    }

    /**
     * Only let images be chosen and uploaded.
     */
    public function images(bool $isImagesOnly = true): static
    {
        $this->isImagesOnly = $isImagesOnly;

        return $this;
    }

    public function isImagesOnly(): bool
    {
        return $this->isImagesOnly;
    }

    public function library(): FileLibrary
    {
        return new FileLibrary($this);
    }

    public function meta(): array
    {
        return [
            'accept' => $this->accept() ?? ($this->isImagesOnly ? 'image/*' : null),
            'image' => $this->isImagesOnly,
        ];
    }

    /**
     * The form submits null, or a file in the library that this field may choose.
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        $isRequired = in_array('required', $this->rulesFor($context, $record), true);

        return [
            $this->attribute => [
                $isRequired ? 'required' : 'nullable',
                'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $path = is_array($value) && is_string($value['path'] ?? null) ? $value['path'] : null;

                    if ($path === null || ! $this->library()->isPickable($path)) {
                        $fail(__('admin::files.not_pickable'));
                    }
                },
            ],
        ];
    }

    public function fill(Model $record, mixed $value): void
    {
        $path = is_array($value) && is_string($value['path'] ?? null) ? $this->library()->path($value['path']) : null;

        $record->setAttribute($this->attribute, $path);
    }

    /**
     * Library files are shared, so replacing one never deletes it.
     */
    public function afterSave(Model $record): void
    {
        //
    }

    /**
     * Library files are shared, so deleting a record never deletes its file.
     */
    public function afterDelete(Model $record): void
    {
        //
    }

    protected function fileTypeRules(): array
    {
        return $this->isImagesOnly ? ['image'] : [];
    }

    /**
     * Library files are shared, so a copy can point to the same file.
     */
    public function isDuplicable(): bool
    {
        return true;
    }
}
