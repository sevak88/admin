<?php

namespace WebtopUs\Admin\Tests\Fixtures;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A custom pivot class, whose casts must apply to pivot fields.
 */
class CrewPivot extends Pivot
{
    protected $table = 'category_crew';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['days' => 'array', 'since' => 'date', 'is_lead' => 'boolean'];
    }
}
