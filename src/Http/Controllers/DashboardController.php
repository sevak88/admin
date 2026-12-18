<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\Admin;
use WebtopUs\Admin\Widgets\Widget;

class DashboardController
{
    /**
     * Describe the widgets the current user may see, in order. A dashboard hidden from them is a 403.
     */
    public function show(Request $request, Admin $admin): JsonResponse
    {
        $user = $this->user($request);
        $dashboard = $admin->currentDashboard();

        abort_unless($dashboard->isVisibleTo($user), 403);

        $widgets = $dashboard->widgetsFor($user);

        return response()->json([
            'data' => [
                'widgets' => array_map(fn (Widget $widget): array => $widget->definition(), $widgets),
            ],
        ]);
    }

    /**
     * Get one widget's data. A widget the user may not see is a 404, like one that does not exist.
     */
    public function widget(Request $request, Admin $admin, string $widget): JsonResponse
    {
        $user = $this->user($request);
        $found = $admin->currentDashboard()->findWidget($widget, $user) ?? abort(404);

        /** @var array<string, mixed> $parameters */
        $parameters = $request->validate($found->dataRules());

        return response()->json(['data' => $found->cachedData($parameters, $user)]);
    }

    private function user(Request $request): Authenticatable
    {
        return $request->user() ?? abort(401);
    }
}
