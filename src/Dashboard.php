<?php

namespace WebtopUs\Admin;

use Illuminate\Contracts\Auth\Authenticatable;
use LogicException;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Widgets\Widget;

/**
 * The admin's home page. Hosts extend it in app/Admin/Dashboard.php and list their widgets.
 */
class Dashboard
{
    /**
     * Get the widgets, in the order they are shown. The default dashboard has none.
     *
     * @return array<int, Widget>
     */
    public function widgets(): array
    {
        return [];
    }

    /**
     * Whether the user may open the dashboard: always, unless it needs the `dashboard.view` permission.
     */
    public function isVisibleTo(Authenticatable $user): bool
    {
        return ! Roles::requiresDashboardPermission() || Roles::grants($user, Roles::VIEW_DASHBOARD);
    }

    /**
     * Get the widgets the user may see, in order. None when the dashboard is hidden from them.
     *
     * @return array<int, Widget>
     *
     * @throws LogicException When two widgets share a key.
     */
    public function widgetsFor(Authenticatable $user): array
    {
        if (! $this->isVisibleTo($user)) {
            return [];
        }

        $widgets = array_filter($this->checkedWidgets(), fn (Widget $widget): bool => $widget->isVisibleTo($user));

        return array_values(array_map(fn (Widget $widget): Widget => $widget->viewedBy($user), $widgets));
    }

    /**
     * Find a widget the user may see by its key.
     */
    public function findWidget(string $key, Authenticatable $user): ?Widget
    {
        foreach ($this->widgetsFor($user) as $widget) {
            if ($widget->key === $key) {
                return $widget;
            }
        }

        return null;
    }

    /**
     * @return array<int, Widget>
     *
     * @throws LogicException When two widgets share a key.
     */
    private function checkedWidgets(): array
    {
        $widgets = $this->widgets();
        $keys = array_map(fn (Widget $widget): string => $widget->key, $widgets);

        foreach (array_count_values($keys) as $key => $count) {
            if ($count > 1) {
                throw new LogicException(static::class." has two widgets with the key [{$key}]. Pass a key as the second argument of make().");
            }
        }

        return $widgets;
    }
}
