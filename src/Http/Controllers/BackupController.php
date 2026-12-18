<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Spatie\Backup\BackupDestination\Backup;
use Symfony\Component\HttpFoundation\StreamedResponse;
use WebtopUs\Admin\Backups\BackupContents;
use WebtopUs\Admin\Backups\Backups;

class BackupController
{
    /**
     * Every backup, newest first, each disk with whether it could be read, the run in progress, the last failure, and what the admin may do.
     */
    public function index(): JsonResponse
    {
        $this->authorizeView();

        $listing = Backups::all();

        return response()->json([
            'data' => $listing['backups'],
            'disks' => $listing['disks'],
            'running' => Backups::running(),
            'failure' => Backups::lastFailure(),
            'abilities' => [
                'create' => Gate::allows(Backups::CREATE_GATE),
                'delete' => Gate::allows(Backups::DELETE_GATE),
            ],
        ]);
    }

    /**
     * Start a backup on the queue. 409 while another one is running.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorizeView();
        abort_unless(Gate::allows(Backups::CREATE_GATE), 403);

        $validated = $request->validate(['contents' => ['required', 'string', Rule::enum(BackupContents::class)]]);
        $contents = BackupContents::from($validated['contents']);
        $name = $request->user()?->getAttribute('name');

        abort_unless(Backups::start($contents, is_string($name) ? $name : ''), 409, __('admin::ui.backups_already_running'));

        return response()->json(['running' => Backups::running()], 202);
    }

    public function download(string $backupDisk, string $backupFile): StreamedResponse
    {
        $this->authorizeView();

        $backup = $this->backup($backupDisk, $backupFile);

        return response()->streamDownload(function () use ($backup): void {
            $stream = $backup->stream();
            fpassthru($stream);
            fclose($stream);
        }, $backupFile, [
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(string $backupDisk, string $backupFile): Response
    {
        $this->authorizeView();
        abort_unless(Gate::allows(Backups::DELETE_GATE), 403);

        abort_unless(Backups::delete($this->backup($backupDisk, $backupFile)), 409, __('admin::ui.backups_delete_failed'));

        return response()->noContent();
    }

    /**
     * Answer 404 while the screen is off or spatie/laravel-backup is missing, so the routes stay cacheable, and 403 without the view gate.
     */
    private function authorizeView(): void
    {
        abort_unless(Backups::isEnabled(), 404);
        abort_unless(Gate::allows(Backups::VIEW_GATE), 403);
    }

    private function backup(string $disk, string $name): Backup
    {
        return Backups::find($disk, $name) ?? abort(404);
    }
}
