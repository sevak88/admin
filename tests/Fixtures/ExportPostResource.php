<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use WebtopUs\Admin\Exports\Export;

/**
 * Posts exported with the list's columns. Archived posts are outside its query.
 */
class ExportPostResource extends PostResource
{
    public static function uriKey(): string
    {
        return 'exported-posts';
    }

    public function export(): ?Export
    {
        return Export::make();
    }
}
