<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use WebtopUs\Admin\Audit\AuditEvent;
use WebtopUs\Admin\Audit\AuditRecorder;
use WebtopUs\Admin\Fields\FieldContext;
use WebtopUs\Admin\Http\Resources\RecordResource;
use WebtopUs\Admin\RecordAction;
use WebtopUs\Admin\Resource;
use WebtopUs\Admin\Support\Trash;

/**
 * Restores soft deleted records, and deletes them for good, one at a time or the whole recycle bin.
 *
 * Both routes find soft deleted records, and only act on those: a record that
 * is not deleted is a 404, as if it were not in the trash.
 */
class TrashController
{
    /**
     * @throws AuthorizationException When the policy refuses the restore ability.
     */
    public function restore(Resource $adminResource, Model&UrlRoutable $adminRecord): JsonResponse
    {
        $this->ensureTrashed($adminResource, $adminRecord);
        $adminResource->authorize(RecordAction::Restore, $adminRecord);

        $before = AuditRecorder::snapshot($adminResource, $adminRecord);

        DB::transaction(function () use ($adminResource, $adminRecord): void {
            Trash::restore($adminRecord);
            $adminResource->tree()?->placeRestored($adminRecord);
        });
        $adminRecord->refresh();

        AuditRecorder::record($adminResource, $adminRecord, AuditEvent::Restored, $before, AuditRecorder::snapshot($adminResource, $adminRecord));

        return (new RecordResource($adminRecord, $adminResource, FieldContext::Detail))
            ->additional(['message' => __('admin::ui.restored', ['title' => $adminResource->title($adminRecord)])])
            ->response();
    }

    /**
     * Delete the record from its table, and let fields remove its files.
     *
     * @throws AuthorizationException When the policy refuses the forceDelete ability.
     */
    public function forceDelete(Resource $adminResource, Model&UrlRoutable $adminRecord): Response
    {
        $this->ensureTrashed($adminResource, $adminRecord);
        $adminResource->authorize(RecordAction::ForceDelete, $adminRecord);

        $before = AuditRecorder::snapshot($adminResource, $adminRecord);

        DB::transaction(function () use ($adminResource, $adminRecord): void {
            $adminResource->beforeRecordDeleted($adminRecord);
            Trash::forceDelete($adminRecord);
        });

        AuditRecorder::record($adminResource, $adminRecord, AuditEvent::ForceDeleted, $before, null);

        $adminResource->afterRecordDeleted($adminRecord);

        return response()->noContent();
    }

    /**
     * Delete every soft deleted record of the resource for good, as Delete permanently does for each.
     *
     * Records whose policy refuses forceDelete are kept and counted, and the rest
     * are deleted in batches, so a large bin is never loaded at once.
     *
     * @throws AuthorizationException When the list is refused, or the resource denies permanent deletes.
     */
    public function empty(Resource $adminResource): JsonResponse
    {
        abort_unless($adminResource->showsTrashedRecords(), 404);

        $adminResource->authorizeAbility('viewAny');

        if (in_array(RecordAction::ForceDelete, $adminResource->deniedActions(), true)) {
            throw new AuthorizationException;
        }

        $deleted = 0;
        $kept = 0;

        foreach (Trash::onlyTrashed($adminResource->query())->lazyById(100) as $record) {
            if (! $adminResource->allows(RecordAction::ForceDelete, $record)) {
                $kept++;

                continue;
            }

            $before = AuditRecorder::snapshot($adminResource, $record);

            DB::transaction(function () use ($adminResource, $record): void {
                $adminResource->beforeRecordDeleted($record);
                Trash::forceDelete($record);
            });

            AuditRecorder::record($adminResource, $record, AuditEvent::ForceDeleted, $before, null, meta: ['empty_bin' => true]);

            $adminResource->afterRecordDeleted($record);
            $deleted++;
        }

        $name = Str::lower($deleted === 1 ? $adminResource->singularLabel() : $adminResource->label());
        $message = __('admin::ui.recycle_bin_emptied', ['count' => $deleted, 'name' => $name]);

        if ($kept > 0) {
            $message .= ' '.trans_choice('admin::ui.recycle_bin_kept', $kept, ['count' => $kept]);
        }

        return response()->json(['data' => ['deleted' => $deleted, 'kept' => $kept], 'message' => $message]);
    }

    private function ensureTrashed(Resource $adminResource, Model $adminRecord): void
    {
        if (! $adminResource->showsTrashedRecords() || ! Trash::isTrashed($adminRecord)) {
            abort(404);
        }
    }
}
