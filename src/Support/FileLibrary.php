<?php

namespace WebtopUs\Admin\Support;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FileAttributes;
use League\Flysystem\StorageAttributes;
use WebtopUs\Admin\Fields\File;
use WebtopUs\Admin\Fields\FileManager;

/**
 * Reads and changes one file manager field's folder on its disk.
 *
 * Every path from a request goes through path(), which refuses anything
 * outside the field's root, so a request can never reach other files.
 *
 * @phpstan-type LibraryItem array{type: 'directory'|'file', name: string, path: string, size: int|null, last_modified: int|null, url: string|null, pickable: bool}
 */
final class FileLibrary
{
    public const PER_PAGE = 60;

    public function __construct(private readonly FileManager $field) {}

    public function root(): string
    {
        return $this->field->directoryName();
    }

    /**
     * Normalise a requested path, or get null when it is outside the root.
     */
    public function path(string $path): ?string
    {
        $path = trim(str_replace('\\', '/', $path), '/');

        if (str_contains($path, "\0")) {
            return null;
        }

        foreach ($path === '' ? [] : explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        $root = $this->root();

        if ($root !== '' && $path !== $root && ! str_starts_with($path, "{$root}/")) {
            return null;
        }

        return $path;
    }

    /**
     * Determine whether the field may store this path as its value.
     */
    public function isPickable(string $path): bool
    {
        $path = $this->path($path);

        return $path !== null && $path !== $this->root() && $this->isPickableName($path) && $this->storage()->fileExists($path);
    }

    /**
     * List one folder, folders first, then files by name.
     *
     * The whole folder is read and sorted, but never its subfolders, so this stays usable on S3.
     *
     * @return array{items: list<LibraryItem>, has_more: bool}
     */
    public function list(string $directory, ?string $search, int $page): array
    {
        $directory = $this->existingDirectory($directory);
        $hidden = trim((string) config('admin.uploads.temporary_directory', 'admin-tmp'), '/');

        $items = [];

        /** @var StorageAttributes $attributes */
        foreach ($this->storage()->getDriver()->listContents($directory, false) as $attributes) {
            $path = $attributes->path();
            $name = basename($path);

            if (str_starts_with($name, '.') || $path === $hidden) {
                continue;
            }

            if ($search !== null && $search !== '' && ! Str::contains($name, $search, ignoreCase: true)) {
                continue;
            }

            $items[] = $attributes->isDir()
                ? $this->directoryItem($path)
                : $this->fileItem($path, $attributes instanceof FileAttributes ? $attributes->fileSize() : null, $attributes->lastModified());
        }

        usort($items, fn (array $first, array $second): int => [$first['type'] === 'file', Str::lower($first['name'])] <=> [$second['type'] === 'file', Str::lower($second['name'])]);

        return [
            'items' => array_slice($items, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'has_more' => count($items) > $page * self::PER_PAGE,
        ];
    }

    /**
     * Store an upload in a folder, keeping its name readable and never overwriting a file.
     *
     * @return LibraryItem
     */
    public function upload(UploadedFile $upload, string $directory): array
    {
        $directory = $this->existingDirectory($directory);
        [$baseName, $extension] = $this->field->safeFileNameParts($upload->getClientOriginalName());
        $path = $this->availablePath($directory, $extension === '' ? $baseName : "{$baseName}.{$extension}");

        $this->storage()->putFileAs(
            $directory,
            $upload,
            basename($path),
            array_filter(['visibility' => $this->field->visibilityName()]),
        );

        return $this->fileItem($path, $upload->getSize() ?: null, now()->getTimestamp());
    }

    /**
     * @return LibraryItem
     */
    public function createFolder(string $directory, string $name): array
    {
        $directory = $this->existingDirectory($directory);
        $name = trim($name);

        if ($name === '' || $name === '.' || $name === '..' || str_starts_with($name, '.') || preg_match('#[/\\\\:*?"<>|\x00-\x1F]#', $name) === 1) {
            throw ValidationException::withMessages(['name' => __('admin::files.invalid_name')]);
        }

        $path = ltrim("{$directory}/{$name}", '/');

        if ($this->storage()->exists($path)) {
            throw ValidationException::withMessages(['name' => __('admin::files.name_taken')]);
        }

        $this->storage()->makeDirectory($path);

        return $this->directoryItem($path);
    }

    /**
     * Move files and folders into a folder. Items already there are left alone.
     *
     * @param  array<int, string>  $paths
     */
    public function move(array $paths, string $destination): void
    {
        $destination = $this->existingDirectory($destination, 'destination');

        foreach ($this->existingItems($paths, $destination) as $path => $isDirectory) {
            if (dirname($path) === $destination || ($destination === '' && ! str_contains($path, '/'))) {
                continue;
            }

            $target = $this->availablePath($destination, basename($path));

            $isDirectory ? $this->transferDirectory($path, $target, isMove: true) : $this->storage()->move($path, $target);
        }
    }

    /**
     * Copy files and folders into a folder. A copy into the same folder gets a new name.
     *
     * @param  array<int, string>  $paths
     */
    public function copy(array $paths, string $destination): void
    {
        $destination = $this->existingDirectory($destination, 'destination');

        foreach ($this->existingItems($paths, $destination) as $path => $isDirectory) {
            $target = $this->availablePath($destination, basename($path));

            $isDirectory ? $this->transferDirectory($path, $target, isMove: false) : $this->storage()->copy($path, $target);
        }
    }

    /**
     * Delete files and folders, with everything inside them.
     *
     * @param  array<int, string>  $paths
     */
    public function delete(array $paths): void
    {
        foreach ($this->existingItems($paths) as $path => $isDirectory) {
            $isDirectory ? $this->storage()->deleteDirectory($path) : $this->storage()->delete($path);
        }
    }

    private function storage(): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return $this->field->storage();
    }

    /**
     * Resolve a folder inside the root. The root counts as existing before anything is stored in it.
     */
    private function existingDirectory(string $directory, string $key = 'directory'): string
    {
        $path = $this->path($directory === '' ? $this->root() : $directory);

        if ($path === null || ($path !== $this->root() && ! $this->storage()->directoryExists($path))) {
            throw ValidationException::withMessages([$key => __('admin::files.missing')]);
        }

        return $path;
    }

    /**
     * Resolve every path first, so one bad path changes nothing.
     *
     * @param  array<int, string>  $paths
     * @return array<string, bool> Paths, with true for folders.
     */
    private function existingItems(array $paths, ?string $destination = null): array
    {
        $items = [];

        foreach (array_values(array_unique($paths)) as $index => $requested) {
            $path = $this->path($requested);
            $isDirectory = $path !== null && $this->storage()->directoryExists($path);

            if ($path === null || $path === $this->root() || (! $isDirectory && ! $this->storage()->fileExists($path))) {
                throw ValidationException::withMessages(["paths.{$index}" => __('admin::files.missing')]);
            }

            if ($isDirectory && $destination !== null && ($destination === $path || str_starts_with($destination, "{$path}/"))) {
                throw ValidationException::withMessages(["paths.{$index}" => __('admin::files.into_itself')]);
            }

            $items[$path] = $isDirectory;
        }

        return $items;
    }

    /**
     * Copy or move a folder file by file, because Flysystem only moves single files.
     */
    private function transferDirectory(string $source, string $target, bool $isMove): void
    {
        $this->storage()->makeDirectory($target);

        foreach ($this->storage()->allDirectories($source) as $directory) {
            $this->storage()->makeDirectory($target.Str::after($directory, $source));
        }

        foreach ($this->storage()->allFiles($source) as $file) {
            $destination = $target.Str::after($file, $source);

            $isMove ? $this->storage()->move($file, $destination) : $this->storage()->copy($file, $destination);
        }

        if ($isMove) {
            $this->storage()->deleteDirectory($source);
        }
    }

    /**
     * Add -2, -3 and so on before the extension until the name is free.
     */
    private function availablePath(string $directory, string $name): string
    {
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $baseName = $extension === '' ? $name : Str::beforeLast($name, ".{$extension}");
        $candidate = $name;

        for ($attempt = 2; $this->storage()->exists(ltrim("{$directory}/{$candidate}", '/')); $attempt++) {
            $candidate = $extension === '' ? "{$baseName}-{$attempt}" : "{$baseName}-{$attempt}.{$extension}";
        }

        return ltrim("{$directory}/{$candidate}", '/');
    }

    private function isPickableName(string $path): bool
    {
        $extension = Str::lower(pathinfo($path, PATHINFO_EXTENSION));

        if (in_array($extension, File::BLOCKED_EXTENSIONS, true)) {
            return false;
        }

        return ! $this->field->isImagesOnly() || in_array($extension, File::IMAGE_EXTENSIONS, true);
    }

    /**
     * @return LibraryItem
     */
    private function directoryItem(string $path): array
    {
        return ['type' => 'directory', 'name' => basename($path), 'path' => $path, 'size' => null, 'last_modified' => null, 'url' => null, 'pickable' => false];
    }

    /**
     * @return LibraryItem
     */
    private function fileItem(string $path, ?int $size, ?int $lastModified): array
    {
        return [
            'type' => 'file',
            'name' => basename($path),
            'path' => $path,
            'size' => $size,
            'last_modified' => $lastModified,
            'url' => URL::signedRoute('admin.api.files.show', ['disk' => $this->field->diskName(), 'path' => $path], absolute: false),
            'pickable' => $this->isPickableName($path),
        ];
    }
}
