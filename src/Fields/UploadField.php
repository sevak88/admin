<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\UploadToken;

/**
 * The upload side of a field that stores files on a Laravel disk: where they go, the rules an upload
 * must pass, and the temporary upload behind each token.
 *
 * File holds one stored file and Gallery a list of them. The upload route
 * serves any UploadField except a FileManager, which uploads to its library.
 */
abstract class UploadField extends Field
{
    /** Extensions a web server may run, or a browser may render as a page. */
    public const BLOCKED_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps',
        'shtml', 'htaccess', 'htm', 'html', 'xhtml', 'svg', 'svgz', 'js', 'mjs',
        'cgi', 'pl', 'asp', 'aspx', 'jsp',
    ];

    /** Extensions browsers show as images. Only these are served inline, so nothing else can run as a page. */
    public const IMAGE_EXTENSIONS = ['avif', 'bmp', 'gif', 'jpeg', 'jpg', 'png', 'webp'];

    protected ?string $disk = null;

    protected ?string $directory = null;

    protected ?string $visibility = null;

    protected bool $isKeepingFiles = false;

    /**
     * Set the disk from config/filesystems.php. The default disk is used otherwise.
     */
    public function disk(string $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    /**
     * Set the folder on the disk where files are stored. The attribute name is used otherwise.
     */
    public function directory(string $directory): static
    {
        $this->directory = $directory;

        return $this;
    }

    /**
     * Set the visibility files are stored with, such as public on S3.
     */
    public function visibility(string $visibility): static
    {
        $this->visibility = $visibility;

        return $this;
    }

    /**
     * Keep stored files when they are replaced, removed or their record is deleted.
     */
    public function keepFiles(bool $isKeepingFiles = true): static
    {
        $this->isKeepingFiles = $isKeepingFiles;

        return $this;
    }

    public function diskName(): string
    {
        $disk = $this->disk ?? config('filesystems.default');

        return is_string($disk) ? $disk : 'local';
    }

    public function visibilityName(): ?string
    {
        return $this->visibility;
    }

    public function directoryName(): string
    {
        return trim($this->directory ?? $this->attribute, '/');
    }

    public function storage(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    /**
     * Get the rules an uploaded file must pass, from the host's rules and the field type.
     *
     * @return array<int, mixed>
     */
    public function uploadRules(FieldContext $context, ?Model $record = null): array
    {
        $hostRules = array_values(array_filter(
            $this->rulesFor($context, $record),
            fn (mixed $rule): bool => ! in_array($rule, ['required', 'nullable', 'sometimes'], true),
        ));

        return ['required', 'file', $this->allowedExtensionRule(), ...$this->fileTypeRules(), ...$hostRules];
    }

    /**
     * Store an upload in the temporary folder, and get the token the form submits.
     */
    public function storeUpload(UploadedFile $upload, Resource $resource, ?Model $record): UploadToken
    {
        $path = $upload->storeAs(
            trim((string) config('admin.uploads.temporary_directory', 'admin-tmp'), '/'),
            (string) Str::ulid(),
            array_filter(['disk' => $this->diskName(), 'visibility' => $this->visibility]),
        );

        if ($path === false) {
            abort(500, 'The upload could not be stored.');
        }

        return new UploadToken(
            disk: $this->diskName(),
            path: $path,
            name: $upload->getClientOriginalName(),
            resource: $resource::uriKey(),
            attribute: $this->attribute,
            record: UploadToken::recordKey($record),
            user: (string) self::currentUserKey(),
            expiresAt: now()->addMinutes(UploadToken::LIFETIME_MINUTES)->getTimestamp(),
        );
    }

    protected function supportsTranslations(): bool
    {
        return false;
    }

    /**
     * Get the rules that make an upload this type of file, such as image.
     *
     * @return array<int, mixed>
     */
    protected function fileTypeRules(): array
    {
        return [];
    }

    /**
     * Get the browser's accept list from mimes, extensions and image rules.
     */
    protected function accept(): ?string
    {
        $accepted = [];

        foreach ($this->rulesFor(FieldContext::Create) as $rule) {
            if (! is_string($rule)) {
                continue;
            }

            if ($rule === 'image') {
                $accepted[] = 'image/*';
            }

            if (str_starts_with($rule, 'mimes:') || str_starts_with($rule, 'extensions:')) {
                foreach (explode(',', Str::after($rule, ':')) as $extension) {
                    $accepted[] = '.'.trim($extension);
                }
            }
        }

        return $accepted === [] ? null : implode(',', array_unique($accepted));
    }

    /**
     * Refuse files a web server could run or a browser could open as a page, whatever the host's rules.
     */
    protected function allowedExtensionRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                return;
            }

            $extensions = [
                strtolower($value->getClientOriginalExtension()),
                strtolower((string) $value->guessExtension()),
            ];

            if (array_intersect($extensions, self::BLOCKED_EXTENSIONS) !== []) {
                $fail(__('validation.uploaded'));
            }
        };
    }

    /**
     * Keep a readable name, with a random suffix so files never overwrite each other.
     */
    protected function storedFileName(string $originalName): string
    {
        [$baseName, $extension] = $this->safeFileNameParts($originalName);
        $suffix = Str::lower(Str::random(8));

        return $extension === '' ? "{$baseName}-{$suffix}" : "{$baseName}-{$suffix}.{$extension}";
    }

    /**
     * Split a client's file name into a slugged base name and a lowercase extension.
     *
     * @return array{0: string, 1: string}
     */
    public function safeFileNameParts(string $originalName): array
    {
        $extension = Str::lower((string) preg_replace('/[^A-Za-z0-9]/', '', pathinfo($originalName, PATHINFO_EXTENSION)));
        $baseName = Str::limit(Str::slug(pathinfo($originalName, PATHINFO_FILENAME)), 100, '') ?: 'file';

        return [$baseName, $extension];
    }

    protected static function currentUserKey(): ?string
    {
        $key = Auth::guard(config('admin.guard'))->id();

        return is_scalar($key) ? (string) $key : null;
    }

    /**
     * Upload tokens and file cleanup are keyed by the resource's own attribute.
     */
    protected function supportsRepeating(): bool
    {
        return false;
    }

    /**
     * Uploads and the file library need their own requests before a value can be saved.
     */
    public function supportsInlineEditing(): bool
    {
        return false;
    }

    /**
     * A stored file belongs to one record, and removing it from either record would delete it for both, so it is not copied.
     */
    public function isDuplicable(): bool
    {
        return false;
    }
}
