<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Navigation\NavigationGroup;

class AdminServiceProvider extends ServiceProvider
{
    /**
     * Group the shop's screens in the sidebar. Resources join a group by returning its key from group().
     */
    public function boot(): void
    {
        Admin::navigationGroups([
            NavigationGroup::make('sales')->label(fn () => __('Sales'))->icon('shopping-bag'),
            NavigationGroup::make('catalog')->label(fn () => __('Catalog'))->icon('coffee'),
            NavigationGroup::make('marketing')->label(fn () => __('Marketing'))->icon('megaphone')->collapsed(),
        ]);
    }
}
