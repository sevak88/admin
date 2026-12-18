<?php

namespace WebtopUs\Admin\Widgets;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use WebtopUs\Admin\Fields\Field;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Http\Resources\RecordResource;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * A short list of a resource's records, such as the latest five orders, with links to view them.
 *
 * Records are read through the resource's query() and shown with its list columns, in the same
 * shape as the list page, so a list widget never shows a record or value the list would hide.
 */
class RecordList extends Widget
{
    /** The most records a list widget shows. Longer lists belong on the resource's own page. */
    public const MAX_RECORDS = 25;

    /** The columns shown when columns() is not called. */
    public const DEFAULT_COLUMNS = 3;

    protected string $width = '1/2';

    /** @var class-string<AdminResource>|null */
    private ?string $resourceClass = null;

    private int $limit = 5;

    private ?string $orderColumn = null;

    /** @var 'asc'|'desc' */
    private string $direction = 'desc';

    /** @var (Closure(Builder<Model>): mixed)|null */
    private ?Closure $constraint = null;

    /** @var array<int, string>|null */
    private ?array $columnAttributes = null;

    private bool $linksToList = true;

    /**
     * List this resource's records.
     *
     * @param  class-string<AdminResource>  $resource
     *
     * @throws InvalidArgumentException When the class is not an admin resource.
     */
    public function resource(string $resource): static
    {
        if (! is_subclass_of($resource, AdminResource::class)) {
            throw new InvalidArgumentException("[{$resource}] is not an admin resource.");
        }

        $this->resourceClass = $resource;

        return $this;
    }

    /**
     * Show this many records, from 1 to MAX_RECORDS. Defaults to 5.
     *
     * @throws InvalidArgumentException Outside that range.
     */
    public function limit(int $limit): static
    {
        if ($limit < 1 || $limit > self::MAX_RECORDS) {
            throw new InvalidArgumentException('A record list shows from 1 to '.self::MAX_RECORDS.' records.');
        }

        $this->limit = $limit;

        return $this;
    }

    /**
     * Order the records by a column. Without it, the newest records by primary key come first.
     *
     * @throws InvalidArgumentException For a direction other than asc or desc.
     */
    public function orderBy(string $column, string $direction = 'desc'): static
    {
        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException("The direction [{$direction}] must be asc or desc.");
        }

        $this->orderColumn = $column;
        $this->direction = $direction;

        return $this;
    }

    /**
     * Show the newest records by a date column first.
     */
    public function latest(string $column = 'created_at'): static
    {
        return $this->orderBy($column);
    }

    /**
     * Narrow the records further, such as to unpaid orders. The resource's query() always applies first.
     *
     * @param  Closure(Builder<Model>): mixed  $constraint
     */
    public function where(Closure $constraint): static
    {
        $this->constraint = $constraint;

        return $this;
    }

    /**
     * Show these list columns, by attribute, in this order. Defaults to the first DEFAULT_COLUMNS list columns.
     *
     * Each attribute must be one of the resource's list columns, so a widget never shows a value the list hides.
     *
     * @param  array<int, string>  $attributes
     *
     * @throws InvalidArgumentException For an empty list.
     */
    public function columns(array $attributes): static
    {
        if ($attributes === []) {
            throw new InvalidArgumentException('A record list needs at least one column.');
        }

        $this->columnAttributes = array_values($attributes);

        return $this;
    }

    /**
     * Leave out the link to the resource's list page.
     */
    public function withoutListLink(): static
    {
        $this->linksToList = false;

        return $this;
    }

    public function component(): string
    {
        return 'records';
    }

    public function isVisibleTo(Authenticatable $user): bool
    {
        return parent::isVisibleTo($user)
            && $this->resourceClass !== null
            && $this->canReadResourceAs($this->resourceClass, $user);
    }

    /**
     * @return array{columns: array<int, array<string, mixed>>, records: array<int, array<string, mixed>>}
     *
     * @throws LogicException Without resource(), or for a column that is not a list column.
     */
    public function data(array $parameters): array
    {
        $resource = $this->adminResource();
        $columns = $this->listedColumns($resource);
        $attributes = array_map(fn (Field $field): string => $field->attribute, $columns);

        $query = $resource->query()->with($resource->relationshipsFor(FieldContext::Index));

        if ($this->constraint !== null) {
            ($this->constraint)($query);
        }

        $model = $resource::newModel();

        $query->reorder()
            ->orderBy($model->qualifyColumn($this->orderColumn ?? $model->getKeyName()), $this->orderColumn === null ? 'desc' : $this->direction)
            ->orderBy($model->qualifyColumn($model->getKeyName()), 'desc');

        $records = $query->limit($this->limit)->get()->map(function (Model $record) use ($resource, $attributes): array {
            $row = (new RecordResource($record, $resource, FieldContext::Index))->toArray(request());

            // Send only the shown columns, not every list column.
            $row['fields'] = array_intersect_key($row['fields'], array_flip($attributes));
            $row['labels'] = (object) array_intersect_key($row['labels'], array_flip($attributes));

            return $row;
        });

        return [
            'columns' => array_map(fn (Field $field): array => $field->toDefinition(), $columns),
            'records' => $records->values()->all(),
        ];
    }

    public function meta(): array
    {
        $resource = $this->resourceClass;

        return [
            'resource' => $resource === null ? null : $resource::uriKey(),
            'resource_label' => $resource === null ? null : app($resource)->label(),
            'links_to_list' => $this->linksToList,
        ];
    }

    /**
     * @throws LogicException Without resource().
     */
    private function adminResource(): AdminResource
    {
        if ($this->resourceClass === null) {
            throw new LogicException("The [{$this->key}] record list needs resource().");
        }

        return app($this->resourceClass);
    }

    /**
     * @return array<int, Field>
     *
     * @throws LogicException For a column that is not a list column.
     */
    private function listedColumns(AdminResource $resource): array
    {
        $available = [];

        foreach ($resource->fieldsFor(FieldContext::Index) as $field) {
            $available[$field->attribute] = $field;
        }

        if ($this->columnAttributes === null) {
            return array_slice(array_values($available), 0, self::DEFAULT_COLUMNS);
        }

        return array_map(function (string $attribute) use ($available, $resource): Field {
            return $available[$attribute] ?? throw new LogicException(
                "The [{$this->key}] record list shows [{$attribute}], which is not a list column of ".$resource::class.'.',
            );
        }, $this->columnAttributes);
    }
}
