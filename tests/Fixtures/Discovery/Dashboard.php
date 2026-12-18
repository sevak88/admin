<?php

namespace WebtopUs\Admin\Tests\Fixtures\Discovery;

use WebtopUs\Admin\Dashboard as AdminDashboard;
use WebtopUs\Admin\Widgets\Metric;

class Dashboard extends AdminDashboard
{
    public function widgets(): array
    {
        return [Metric::make('Discovered')->value(fn (): int => 1)];
    }
}
