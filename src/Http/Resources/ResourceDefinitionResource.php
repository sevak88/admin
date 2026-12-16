<?php

namespace Sevak88\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Sevak88\Admin\Actions\Action;
use Sevak88\Admin\Actions\BulkAction;
use Sevak88\Admin\Fields\Field;
use Sevak88\Admin\Fields\FieldContext;
use Sevak88\Admin\Filters\Filter;
use Sevak88\Admin\RecordAction;
use Sevak88\Admin\Resource as AdminResource;
use Sevak88\Admin\Screens\ScreenView;

/**
 * @property AdminResource $resource
 */
class ResourceDefinitionResource extends JsonResource
{
    /** @var string|null */
    public static $wrap = 'data';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $adminResource = $this->resource;

        return [
            'uri_key' => $adminResource::uriKey(),
            'label' => $adminResource->label(),
            'singular_label' => $adminResource->singularLabel(),
            'icon' => $adminResource->icon(),
            'group' => $adminResource->group(),
            'per_page' => $adminResource->perPage(),
            'per_page_options' => $adminResource->pageSizes(),
            'searchable' => $adminResource->searchableAttributes() !== [],
            'abilities' => [
                'view_any' => $adminResource->permits('viewAny'),
                'create' => $adminResource->allows(RecordAction::Create),
            ],
            'fields' => array_map(
                fn (Field $field): array => $field->toDefinition(),
                $adminResource->flatFields(),
            ),
            'tabs' => $adminResource->tabs(),
            'layout' => $adminResource->layout(),
            'views' => (object) array_map(
                fn (ScreenView $view): array => $view->toDefinition(),
                $adminResource->screenViews(),
            ),
            'actions' => array_map(
                fn (Action $action): array => $action->toDefinition(),
                $adminResource->standaloneActionsFor($request->user()),
            ),
            'bulk_actions' => array_map(
                fn (BulkAction $action): array => $action->toDefinition($adminResource->showsTrashedRecords()),
                $adminResource->bulkActionsFor($request->user()),
            ),
            'export' => $adminResource->exportFor($request->user())?->toDefinition(),
            'duplicate' => $adminResource->duplicateFor($request->user())?->toDefinition(),
            'soft_deletes' => $adminResource->showsTrashedRecords(),
            'reorder' => $adminResource->reorderFor($request->user()) !== null,
            'tree' => $adminResource->tree()?->toDefinition(),
            'global_search' => $adminResource->globalSearchFor($request->user()) !== null,
            'filters' => array_map(
                fn (Filter $filter): array => $filter->toDefinition(),
                $adminResource->filtersFor($request->user()),
            ),
            'columns' => array_map(
                fn (Field $field): array => [
                    ...$field->toDefinition(),
                    'inline_editable' => $adminResource->inlineEditField($field->attribute) !== null,
                ],
                $adminResource->fieldsFor(FieldContext::Index),
            ),
        ];
    }
}
