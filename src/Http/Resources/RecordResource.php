<?php

namespace WebtopUs\Admin\Http\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use WebtopUs\Admin\Actions\Action;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\Trash;

/**
 * @property Model $resource
 */
class RecordResource extends JsonResource
{
    /** @var string|null */
    public static $wrap = 'data';

    /**
     * @param  array{parent: mixed, depth: int, children: int}|null  $tree  The record's place in a nested list, or null.
     */
    public function __construct(
        Model $record,
        private readonly Resource $adminResource,
        private readonly FieldContext $context,
        private readonly ?array $tree = null,
    ) {
        parent::__construct($record);
    }

    /**
     * Only declared fields are exposed, never the whole model.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fields = [];
        $labels = [];
        $isReadContext = $this->context === FieldContext::Index || $this->context === FieldContext::Detail;
        $hidden = $this->adminResource->hiddenAttributesFor($this->resource);

        foreach ($this->adminResource->fieldsFor($this->context) as $field) {
            // Lists and pages leave out a value its condition hides. A form keeps it, so the field can show again.
            if ($isReadContext && in_array($field->attribute, $hidden, true)) {
                $fields[$field->attribute] = null;

                continue;
            }

            $fields[$field->attribute] = $field->resolve($this->resource);

            $label = $field->resolveLabel($this->resource);

            // A map of key => text is sent as an object, because JsonResource renumbers arrays with numeric keys.
            if ($label !== null) {
                $labels[$field->attribute] = is_array($label) ? (object) $label : $label;
            }
        }

        // A soft deleted record can only be read, restored or deleted for good, so nothing else is offered.
        $isTrashed = Trash::isTrashed($this->resource);

        return [
            'id' => $this->resource->getRouteKey(),
            ...($this->tree === null ? [] : ['tree' => $this->tree]),
            'title' => $this->adminResource->title($this->resource),
            'fields' => $fields,
            'labels' => $labels,
            'hidden' => $hidden,
            'trashed' => $isTrashed,
            'deleted_at' => Trash::deletedAt($this->resource),
            'abilities' => [
                'view' => $this->adminResource->allows(RecordAction::View, $this->resource),
                'update' => ! $isTrashed && $this->adminResource->allows(RecordAction::Update, $this->resource),
                'delete' => ! $isTrashed && $this->adminResource->allows(RecordAction::Delete, $this->resource),
                'restore' => $this->adminResource->allowsTrashAction(RecordAction::Restore, $this->resource),
                'force_delete' => $this->adminResource->allowsTrashAction(RecordAction::ForceDelete, $this->resource),
                'duplicate' => ! $isTrashed && $this->adminResource->duplicateFor($request->user(), $this->resource) !== null,
                'audit' => $isReadContext && $this->adminResource->auditVisibleTo($request->user(), $this->resource),
            ],
            'actions' => $isReadContext && ! $isTrashed
                ? array_map(
                    fn (Action $action): array => $action->toDefinition($this->resource),
                    $this->adminResource->recordActionsFor($request->user(), $this->resource),
                )
                : [],
        ];
    }
}
