<?php

namespace WebtopUs\Admin\Exports;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * Turns on the list's Export button, and sets the columns, formats and limits.
 *
 * Return one from Resource::export(). Columns name fields of fields() or
 * columns() by attribute, or are Field objects of their own, which are display only.
 * Without columns(), the export has the list's columns.
 *
 * @phpstan-consistent-constructor
 */
class Export
{
    /** @var array<int, string|Field>|null */
    protected ?array $columns = null;

    /** @var list<ExportFormat> */
    protected array $formats = [ExportFormat::Csv, ExportFormat::Xlsx];

    protected ?string $filename = null;

    protected ?int $maxRows = null;

    /** @var (Closure(Authenticatable): bool)|null */
    protected ?Closure $userCondition = null;

    public static function make(): static
    {
        return new static;
    }

    /**
     * Set the columns, in order: attributes of fields in fields() or columns(), or Field objects for export-only columns.
     *
     * @param  array<int, string|Field>  $columns
     *
     * @throws InvalidArgumentException When the list is empty.
     */
    public function columns(array $columns): static
    {
        if ($columns === []) {
            throw new InvalidArgumentException('An export needs at least one column. Return null from Resource::export() to turn exports off.');
        }

        $this->columns = array_values($columns);

        return $this;
    }

    /**
     * Set the formats offered, in order. The default is CSV and XLSX.
     *
     * @throws InvalidArgumentException When no format is given.
     */
    public function formats(ExportFormat ...$formats): static
    {
        if ($formats === []) {
            throw new InvalidArgumentException('An export needs at least one format.');
        }

        $this->formats = array_values(array_unique($formats, SORT_REGULAR));

        return $this;
    }

    /**
     * Set the start of the file name. The date and time and the extension are added to it.
     *
     * @throws InvalidArgumentException When nothing is left after removing characters other than letters, digits, dots, hyphens and underscores.
     */
    public function filename(string $filename): static
    {
        $safe = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename), '-.');

        if ($safe === '') {
            throw new InvalidArgumentException("[{$filename}] cannot be used as an export file name. Use letters, digits, dots, hyphens and underscores.");
        }

        $this->filename = $safe;

        return $this;
    }

    /**
     * Set the most rows an export of all matching records may have. The default is admin.export.max_rows.
     *
     * @throws InvalidArgumentException When the limit is below 1.
     */
    public function maxRows(int $maxRows): static
    {
        if ($maxRows < 1) {
            throw new InvalidArgumentException('An export row limit must be 1 or more.');
        }

        $this->maxRows = $maxRows;

        return $this;
    }

    /**
     * Offer the export only to admins the callback accepts. Checked again when it runs.
     *
     * @param  Closure(Authenticatable): bool  $callback
     */
    public function canRun(Closure $callback): static
    {
        $this->userCondition = $callback;

        return $this;
    }

    public function isAvailableTo(?Authenticatable $user): bool
    {
        return $this->userCondition === null || ($user !== null && ($this->userCondition)($user) === true);
    }

    /**
     * Get the formats offered that this server can write.
     *
     * @return list<ExportFormat>
     */
    public function availableFormats(): array
    {
        return array_values(array_filter($this->formats, fn (ExportFormat $format): bool => $format->isAvailable()));
    }

    public function format(string $key): ?ExportFormat
    {
        $format = ExportFormat::tryFrom($key);

        return in_array($format, $this->availableFormats(), true) ? $format : null;
    }

    public function rowLimit(): int
    {
        $configured = config('admin.export.max_rows', 10000);

        return $this->maxRows ?? (is_numeric($configured) ? max(1, (int) $configured) : 10000);
    }

    /**
     * Get the columns, as fields. Each reads its value with Field::exportValue().
     *
     * @return list<Field>
     *
     * @throws LogicException When a column names no field, a field cannot be exported, or an attribute is listed twice.
     */
    public function columnsFor(AdminResource $resource): array
    {
        if ($this->columns === null) {
            return array_values(array_filter(
                $resource->fieldsFor(FieldContext::Index),
                fn (Field $field): bool => $field->isExportable(),
            ));
        }

        $fields = [];

        foreach ($this->columns as $column) {
            $field = is_string($column) ? $this->declaredField($resource, $column) : $column;

            if ($field === null) {
                throw new LogicException($resource::class." exports the [{$column}] column, but no field in fields() or columns() has that attribute.");
            }

            if (! $field->isExportable()) {
                throw new LogicException($resource::class." exports the [{$field->attribute}] column, but ".$field::class.' cannot be exported.');
            }

            $fields[] = $field;
        }

        $attributes = array_map(fn (Field $field): string => $field->attribute, $fields);

        foreach (array_count_values($attributes) as $attribute => $count) {
            if ($count > 1) {
                throw new LogicException($resource::class." exports the [{$attribute}] column more than once.");
            }
        }

        return $fields;
    }

    /**
     * Find a field of fields() by attribute, then a list column, which is display only like an export.
     */
    private function declaredField(AdminResource $resource, string $attribute): ?Field
    {
        foreach ($resource->columns() ?? [] as $column) {
            if ($column->attribute === $attribute && $resource->field($attribute) === null) {
                return $column;
            }
        }

        return $resource->field($attribute);
    }

    /**
     * Get the downloaded file's name, such as posts-2026-11-18-143000.csv.
     */
    public function downloadName(AdminResource $resource, ExportFormat $format): string
    {
        $base = $this->filename ?? $resource::uriKey();

        return "{$base}-".now()->format('Y-m-d-His').".{$format->value}";
    }

    /**
     * @return array{formats: list<array{key: string, label: string}>, max_rows: int}
     */
    public function toDefinition(): array
    {
        return [
            'formats' => array_map(
                fn (ExportFormat $format): array => ['key' => $format->value, 'label' => $format->label()],
                $this->availableFormats(),
            ),
            'max_rows' => $this->rowLimit(),
        ];
    }
}
