<?php

namespace WebtopUs\Admin\Fields;

use WebtopUs\Admin\Resource as AdminResource;

/**
 * A field whose options are records of another resource.
 *
 * The options route serves any field that implements it, searching and
 * scoping through the related resource.
 */
interface ChoosesRelatedRecords
{
    public function relatedResource(): AdminResource;
}
