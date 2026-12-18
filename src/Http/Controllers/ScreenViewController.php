<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Screens\Screen;
use WebtopUs\Admin\Support\Trash;

/**
 * Renders the Blade views a resource names in views(), behind the same checks as the screens they replace.
 */
class ScreenViewController
{
    public function __construct(private readonly ViewFactory $views) {}

    /**
     * Render the list or the create screen.
     */
    public function resource(Resource $adminResource, Screen $screen): JsonResponse
    {
        if ($screen === Screen::Create) {
            $adminResource->authorize(RecordAction::Create);
        } else {
            $adminResource->authorizeAbility('viewAny');
        }

        return $this->render($adminResource, $screen, null);
    }

    /**
     * Render a screen about one record.
     *
     * @throws AuthorizationException When the admin may not open the screen for this record.
     */
    public function record(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord, Screen $screen): JsonResponse
    {
        if ($screen === Screen::Edit) {
            // The route also finds soft deleted records, for the other screens. Those cannot be edited.
            abort_if(Trash::isTrashed($adminRecord), 404);

            $adminResource->authorize(RecordAction::Update, $adminRecord);
        } else {
            $adminResource->authorize(RecordAction::View, $adminRecord);
        }

        if ($screen === Screen::History && ! $adminResource->auditVisibleTo($request->user(), $adminRecord)) {
            throw new AuthorizationException;
        }

        return $this->render($adminResource, $screen, $adminRecord);
    }

    private function render(Resource $adminResource, Screen $screen, ?Model $record): JsonResponse
    {
        $view = $adminResource->screenViews()[$screen->value] ?? null;

        abort_if($view === null || $view->isVue, 404);

        return new JsonResponse(['data' => [
            'html' => $this->views->first([$view->name], [
                'resource' => $adminResource,
                'record' => $record,
                'screen' => $screen->value,
            ])->render(),
            'title' => $record === null ? null : $adminResource->title($record),
        ]]);
    }
}
