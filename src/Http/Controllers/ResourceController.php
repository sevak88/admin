<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\Http\Resources\ResourceDefinitionResource;
use WebtopUs\Admin\Resource;

class ResourceController
{
    /**
     * List the resources the current user may browse, in sidebar order.
     */
    public function index(Admin $admin): AnonymousResourceCollection
    {
        $resources = array_values(array_filter(
            $admin->registeredResources(),
            fn (Resource $resource): bool => $resource->permits('viewAny'),
        ));

        return ResourceDefinitionResource::collection($admin->inNavigationOrder($resources));
    }

    /**
     * Describe one resource and its fields.
     */
    public function show(Resource $adminResource): ResourceDefinitionResource
    {
        $adminResource->authorizeAbility('viewAny');

        return new ResourceDefinitionResource($adminResource);
    }
}
