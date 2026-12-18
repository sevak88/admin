<?php

namespace WebtopUs\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * A page of a nested resource's tree: its top level records, each followed by everything under it.
 *
 * The page counts top level records only, so `meta.from` and `meta.to` number
 * those, as `meta.total` does, not every row the page sends.
 */
class TreeRecordCollection extends AnonymousResourceCollection
{
    public function __construct(mixed $resource, private readonly ?int $from, private readonly ?int $to)
    {
        parent::__construct($resource, RecordResource::class);
    }

    /**
     * @param  array<string, mixed>  $paginated
     * @param  array{meta: array<string, mixed>}  $default
     * @return array{meta: array<string, mixed>}
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        $default['meta']['from'] = $this->from;
        $default['meta']['to'] = $this->to;

        return $default;
    }
}
