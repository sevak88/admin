<?php

namespace WebtopUs\Admin\Fields;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A relationship field whose choices can be narrowed with `scopeOptions()`, such as from `dependsOn()`.
 *
 * The options route and the field's own validation both read `optionsQuery()`,
 * so a narrowed list is also what the server accepts.
 */
interface ChoosesScopedRecords extends ChoosesRelatedRecords
{
    /**
     * @return Builder<Model>
     */
    public function optionsQuery(): Builder;
}
