<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;

class GlobalSearchController
{
    /**
     * The shortest term searched, so one letter does not match most records.
     */
    public const int MIN_LENGTH = 2;

    /**
     * Search every resource with Resource::globalSearch() that the admin may list, in registration order.
     *
     * Each resource searches its own searchable fields through its query(), newest first.
     * Records the admin may neither view nor edit are left out, and resources with no result are not sent.
     */
    public function __invoke(Request $request, Admin $admin): JsonResponse
    {
        /** @var array{q: string} $validated */
        $validated = $request->validate(['q' => ['required', 'string', 'min:'.self::MIN_LENGTH, 'max:255']]);

        $term = trim($validated['q']);
        $groups = [];

        foreach ($admin->registeredResources() as $resource) {
            $search = $resource->globalSearchFor($request->user());

            if ($search === null) {
                continue;
            }

            $query = $resource->applySearch($resource->query(), $term);
            $records = $resource->applySort($query, null, 'desc')->limit($search->resultLimit() + 1)->get();
            $hasMore = $records->count() > $search->resultLimit();

            $results = $records->take($search->resultLimit())
                ->map(fn (Model $record): ?array => $this->result($resource, $search->subtitleFor(...), $record))
                ->filter()
                ->values()
                ->all();

            if ($results === []) {
                continue;
            }

            $groups[] = [
                'resource' => $resource::uriKey(),
                'label' => $resource->label(),
                'icon' => $resource->icon(),
                'results' => $results,
                'has_more' => $hasMore,
            ];
        }

        return new JsonResponse(['data' => $groups, 'meta' => ['query' => $term]]);
    }

    /**
     * @param  \Closure(Model): (string|null)  $subtitle
     * @return array{id: mixed, title: string, subtitle: string|null, view: bool, update: bool}|null
     */
    private function result(Resource $resource, \Closure $subtitle, Model $record): ?array
    {
        $canView = $resource->allows(RecordAction::View, $record);
        $canUpdate = $resource->allows(RecordAction::Update, $record);

        if (! $canView && ! $canUpdate) {
            return null;
        }

        return [
            'id' => $record->getRouteKey(),
            'title' => $resource->title($record),
            'subtitle' => $subtitle($record),
            'view' => $canView,
            'update' => $canUpdate,
        ];
    }
}
