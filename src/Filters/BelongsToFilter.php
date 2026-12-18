<?php

namespace WebtopUs\Admin\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use WebtopUs\Admin\Resource as AdminResource;

/**
 * Filters by one related record, chosen from the related resource as the BelongsTo field chooses it.
 *
 * The column is the relationship name, such as `category`.
 */
class BelongsToFilter extends Filter
{
    /** @var class-string<AdminResource>|null */
    protected ?string $relatedResource = null;

    public function component(): string
    {
        return 'belongs-to';
    }

    /**
     * @param  class-string<AdminResource>  $resource
     */
    public function resource(string $resource): static
    {
        $this->relatedResource = $resource;

        return $this;
    }

    /**
     * @throws LogicException When no related resource is set.
     */
    public function relatedResource(): AdminResource
    {
        if ($this->relatedResource === null) {
            throw new LogicException("The [{$this->key}] filter needs ->resource(ExampleResource::class).");
        }

        return app($this->relatedResource);
    }

    /**
     * A chosen key must be inside the related resource's query(), so its scoping also limits what can be filtered by.
     */
    public function rules(): array
    {
        return [
            '' => [
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_scalar($value) || ! $this->relatedResource()->query()->whereKey($value)->exists()) {
                        $fail(__('validation.exists'));
                    }
                },
            ],
        ];
    }

    /**
     * @throws LogicException When the model has no BelongsTo relationship of that name.
     */
    public function apply(Builder $query, mixed $value): Builder
    {
        $model = $query->getModel();
        $relation = method_exists($model, $this->column) ? $model->{$this->column}() : null;

        if (! $relation instanceof BelongsTo) {
            throw new LogicException('The ['.$this->key.'] filter needs a ['.$this->column.'()] BelongsTo relationship on '.$model::class.'.');
        }

        return $query->where($relation->getQualifiedForeignKeyName(), $value);
    }

    public function valueLabel(mixed $value): ?string
    {
        $related = $this->relatedResource();
        $record = $related->query()->whereKey($value)->first();

        return $record instanceof Model ? $related->title($record) : null;
    }

    public function meta(): array
    {
        return ['resource' => $this->relatedResource()::uriKey()];
    }
}
