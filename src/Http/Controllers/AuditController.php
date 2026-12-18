<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use WebtopUs\Admin\Models\AdminAuditLog;
use WebtopUs\Admin\Resource;

class AuditController
{
    /**
     * The number of history entries in one page.
     */
    private const int PER_PAGE = 20;

    /**
     * List a record's history, newest first.
     *
     * @throws AuthorizationException When the admin may not read the record's history.
     */
    public function index(Request $request, Resource $adminResource, Model&UrlRoutable $adminRecord): JsonResponse
    {
        abort_if($adminResource->audit() === null, 404);

        if (! $adminResource->auditVisibleTo($request->user(), $adminRecord)) {
            throw new AuthorizationException;
        }

        $entries = AdminAuditLog::query()
            ->where('auditable_type', $adminRecord->getMorphClass())
            ->where('auditable_id', (string) $adminRecord->getKey())
            ->orderByDesc('id')
            ->simplePaginate(self::PER_PAGE);

        return new JsonResponse([
            'data' => $entries->getCollection()->map(fn (AdminAuditLog $entry): array => [
                'id' => $entry->id,
                'event' => $entry->event,
                'action' => $entry->action,
                'user' => $entry->user_name,
                'changes' => (object) $entry->changes,
                'meta' => (object) ($entry->meta ?? []),
                'created_at' => $entry->created_at?->toIso8601String(),
            ])->all(),
            'meta' => ['has_more' => $entries->hasMorePages(), 'page' => $entries->currentPage()],
        ]);
    }
}
