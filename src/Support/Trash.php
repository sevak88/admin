<?php

namespace WebtopUs\Admin\Support;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LogicException;

/**
 * Soft deletes for models using Laravel's SoftDeletes trait, without relying on its builder macros.
 */
final class Trash
{
    /**
     * Whether the model keeps deleted records, through the SoftDeletes trait.
     *
     * @param  Model|class-string<Model>  $model
     */
    public static function isUsedBy(Model|string $model): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($model), true);
    }

    /**
     * Whether the record was soft deleted.
     */
    public static function isTrashed(Model $record): bool
    {
        return self::isUsedBy($record) && $record->getAttribute(self::deletedAtColumn($record)) !== null;
    }

    /**
     * Whether the record is soft deleted and still in its table, so it can be restored.
     *
     * A force deleted record may still carry its deleted at time, so it counts as gone.
     */
    public static function isRestorable(Model $record): bool
    {
        return $record->exists && self::isTrashed($record);
    }

    /**
     * When the record was soft deleted, as ISO 8601, or null when it was not.
     */
    public static function deletedAt(Model $record): ?string
    {
        if (! self::isTrashed($record)) {
            return null;
        }

        $deletedAt = $record->getAttribute(self::deletedAtColumn($record));

        return $deletedAt instanceof DateTimeInterface ? $deletedAt->format(DATE_ATOM) : (string) $deletedAt;
    }

    /**
     * Include soft deleted records in the query.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function withTrashed(Builder $query): Builder
    {
        return $query->withoutGlobalScope(SoftDeletingScope::class);
    }

    /**
     * Limit the query to soft deleted records.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function onlyTrashed(Builder $query): Builder
    {
        return self::withTrashed($query)->whereNotNull($query->qualifyColumn(self::deletedAtColumn($query->getModel())));
    }

    /**
     * Bring a soft deleted record back.
     */
    public static function restore(Model $record): void
    {
        self::callTrait($record, 'restore');
    }

    /**
     * Delete the record from the table, even when the model keeps deleted records.
     */
    public static function forceDelete(Model $record): void
    {
        self::callTrait($record, 'forceDelete');
    }

    /**
     * @throws LogicException When the model does not use SoftDeletes.
     */
    private static function deletedAtColumn(Model $model): string
    {
        $column = self::callTrait($model, 'getDeletedAtColumn');

        return is_string($column) ? $column : 'deleted_at';
    }

    /**
     * @throws LogicException When the model does not use SoftDeletes.
     */
    private static function callTrait(Model $model, string $method): mixed
    {
        if (! self::isUsedBy($model)) {
            throw new LogicException($model::class.' does not use the SoftDeletes trait.');
        }

        /** @var callable(): mixed $callback */
        $callback = [$model, $method];

        return $callback();
    }
}
