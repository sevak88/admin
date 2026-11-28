<?php

namespace Sevak88\Admin\Tests\Fixtures\Discovery;

use Sevak88\Admin\Dashboard as AdminDashboard;
use Sevak88\Admin\Widgets\Metric;

class Dashboard extends AdminDashboard
{
    public function widgets(): array
    {
        return [Metric::make('Discovered')->value(fn (): int => 1)];
    }
}
