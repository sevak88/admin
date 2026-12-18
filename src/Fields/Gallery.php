<?php

namespace WebtopUs\Admin\Fields;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\Trash;
use WebtopUs\Admin\Support\UploadToken;

/**
 * An ordered list of uploaded images, or with files() any allowed files, stored as JSON in one column.
 *
 * It shares File's upload route, tokens, blocked extensions and signed URLs, through UploadField.
 * Without altText() the column holds a list of paths, and with it a list of
 * {path, alt} objects. Either shape is read, so the option can change later.
 */
class Gallery extends UploadField
{
    private bool $acceptsAnyFile = false;

    private bool $hasAltText = false;

    private int $minFiles = 0;

    private ?int $maxFiles = null;

    public function component(): string
    {
        return 'gallery';
    }

    /**
     * Accept any allowed file, shown by name, instead of only images.
     */
    public function files(bool $acceptsAnyFile = true): static
    {
        $this->acceptsAnyFile = $acceptsAnyFile;

        return $this;
    }

    /**
     * Ask for alt text for each item, stored beside its path.
     */
    public function altText(bool $hasAltText = true): static
    {
        $this->hasAltText = $hasAltText;

        return $this;
    }

    /**
     * Require at least this many files. One or more makes the field required.
     */
    public function minFiles(int $minFiles): static
    {
        if ($minFiles < 0 || ($this->maxFiles !== null && $minFiles > $this->maxFiles)) {
            throw new InvalidArgumentException("The minimum number of files must be between 0 and the maximum, [{$minFiles}] given.");
        }

        $this->minFiles = $minFiles;

        return $this;
    }

    /**
     * Allow at most this many files.
     */
    public function maxFiles(int $maxFiles): static
    {
        if ($maxFiles < 1 || $maxFiles < $this->minFiles) {
            throw new InvalidArgumentException("The maximum number of files must be at least 1 and the minimum, [{$maxFiles}] given.");
        }

        $this->maxFiles = $maxFiles;

        return $this;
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
            'accept' => $this->accept() ?? ($this->acceptsAnyFile ? null : 'image/*'),
            'image' => ! $this->acceptsAnyFile,
            'alt_text' => $this->hasAltText,
            'min_files' => $this->minFiles,
            'max_files' => $this->maxFiles,
        ];
    }

    /**
     * A minimum of one or more files makes the list itself required.
     */
    public function rulesFor(FieldContext $context, ?Model $record = null): array
    {
        $rules = parent::rulesFor($context, $record);

        return $this->minFiles > 0 && ! in_array('required', $rules, true) ? ['required', ...$rules] : $rules;
    }

    /**
     * The form submits the whole list: new uploads as {token}, kept files as {path}, each with alt text when asked.
     *
     * A kept file may come back exactly as resolve() sent it, so its name and
     * url keys are accepted and ignored, like alt without altText().
     *
     * The host's file rules were already checked on upload, so here only the
     * list, its limits and each item's origin are checked.
     */
    public function validationRules(FieldContext $context, ?Model $record = null): array
    {
        $isRequired = in_array('required', $this->rulesFor($context, $record), true);

        return [
            $this->attribute => [
                $isRequired ? 'required' : 'nullable',
                'array',
                'list',
                ...($this->minFiles > 0 ? ["min:{$this->minFiles}"] : []),
                ...($this->maxFiles === null ? [] : ["max:{$this->maxFiles}"]),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $paths = array_filter(array_map(fn (mixed $item): mixed => is_array($item) ? ($item['path'] ?? null) : null, (array) $value), is_string(...));

                    if (count($paths) !== count(array_unique($paths))) {
                        $fail(__('validation.distinct'));
                    }
                },
            ],
            "{$this->attribute}.*" => [
                'required',
                'array:token,path,name,url,alt',
                function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (! $this->isAcceptedItem($value, $record)) {
                        $fail(__('validation.uploaded'));
                    }
                },
            ],
            ...($this->hasAltText ? ["{$this->attribute}.*.alt" => ['nullable', 'string', 'max:255']] : []),
        ];
    }

    public function validationAttributes(): array
    {
        return [
            $this->attribute => $this->label,
            "{$this->attribute}.*" => __('admin::ui.repeater_item_attribute', ['field' => $this->label]),
            "{$this->attribute}.*.alt" => __('admin::ui.gallery_alt_attribute', ['field' => $this->label]),
        ];
    }

    /**
     * Get every stored file in order, each with a signed admin URL and its alt text, or null.
     *
     * @return list<array{path: string, name: string, url: string, alt: string|null}>
     */
    public function resolve(Model $record): array
    {
        return array_map(fn (array $item): array => [
            'path' => $item['path'],
            'name' => basename($item['path']),
            'url' => URL::signedRoute('admin.api.files.show', ['disk' => $this->diskName(), 'path' => $item['path']], absolute: false),
            'alt' => $item['alt'],
        ], $this->storedItems($record->getAttribute($this->attribute)));
    }

    /**
     * Move new uploads into place, keep stored files, and save the list in the submitted order.
     */
    public function fill(Model $record, mixed $value): void
    {
        $items = [];

        foreach (is_array($value) ? array_values($value) : [] as $submitted) {
            if (! is_array($submitted)) {
                continue;
            }

            $path = is_string($submitted['token'] ?? null) ? $this->moveUpload($submitted['token']) : ($submitted['path'] ?? null);

            if (! is_string($path)) {
                continue;
            }

            $alt = is_string($submitted['alt'] ?? null) && trim($submitted['alt']) !== '' ? trim($submitted['alt']) : null;
            $items[] = $this->hasAltText ? ['path' => $path, 'alt' => $alt] : $path;
        }

        $record->setAttribute(
            $this->attribute,
            $record->hasCast($this->attribute) ? $items : json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * Delete the files that the saved list no longer holds.
     */
    public function afterSave(Model $record): void
    {
        if ($this->isKeepingFiles || ! $record->wasChanged($this->attribute)) {
            return;
        }

        $removed = array_diff(
            $this->storedPaths($record->getPrevious()[$this->attribute] ?? null),
            $this->storedPaths($record->getAttribute($this->attribute)),
        );

        if ($removed !== []) {
            $this->storage()->delete(array_values($removed));
        }
    }

    /**
     * Delete every file with its record. A soft-deleted record keeps them, so it can be restored.
     */
    public function afterDelete(Model $record): void
    {
        if ($this->isKeepingFiles || Trash::isRestorable($record)) {
            return;
        }

        $paths = $this->storedPaths($record->getAttribute($this->attribute));

        if ($paths !== []) {
            $this->storage()->delete($paths);
        }
    }

    protected function fileTypeRules(): array
    {
        return $this->acceptsAnyFile ? [] : ['image'];
    }

    /**
     * Read either stored shape: a list of paths, or a list of {path, alt}. Anything else is dropped.
     *
     * @return list<array{path: string, alt: string|null}>
     */
    private function storedItems(mixed $stored): array
    {
        $items = [];

        foreach ($this->storedList($stored) as $item) {
            if (is_string($item) && $item !== '') {
                $items[] = ['path' => $item, 'alt' => null];
            } elseif (is_array($item) && is_string($item['path'] ?? null) && $item['path'] !== '') {
                $items[] = ['path' => $item['path'], 'alt' => is_string($item['alt'] ?? null) ? $item['alt'] : null];
            }
        }

        return $items;
    }

    /**
     * @return list<string>
     */
    private function storedPaths(mixed $stored): array
    {
        return array_column($this->storedItems($stored), 'path');
    }

    /**
     * An item is a valid upload token for this field, record and user, or a path the record already has.
     */
    private function isAcceptedItem(mixed $item, ?Model $record): bool
    {
        if (! is_array($item)) {
            return false;
        }

        if (is_string($item['token'] ?? null)) {
            $resource = request()->route('adminResource');
            $token = UploadToken::decode($item['token']);

            return $resource instanceof Resource
                && $token !== null
                && $token->isFor($resource, $this, $record, self::currentUserKey())
                && $this->storage()->exists($token->path);
        }

        return $record !== null
            && is_string($item['path'] ?? null)
            && in_array($item['path'], $this->storedPaths($record->getAttribute($this->attribute)), true);
    }

    private function moveUpload(string $encodedToken): ?string
    {
        $token = UploadToken::decode($encodedToken);

        if ($token === null) {
            return null;
        }

        $path = ltrim($this->directoryName().'/'.$this->storedFileName($token->name), '/');

        $this->storage()->move($token->path, $path);

        return $path;
    }

    /**
     * Export the stored paths, in order, joined by commas.
     */
    public function exportValue(Model $record): ?string
    {
        $paths = $this->storedPaths($record->getAttribute($this->attribute));

        return $paths === [] ? null : implode(', ', $paths);
    }
}
