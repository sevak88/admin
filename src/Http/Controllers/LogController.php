<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use WebtopUs\Admin\Logs\LogFiles;

class LogController
{
    /**
     * The log files, newest first, and whether the admin may delete them.
     */
    public function index(): JsonResponse
    {
        $this->authorizeView();

        return response()->json([
            'data' => LogFiles::files(),
            'abilities' => ['delete' => Gate::allows(LogFiles::DELETE_GATE)],
        ]);
    }

    /**
     * A page of a file's entries, newest first. `before` is the byte offset the previous page gave as `next`.
     */
    public function show(Request $request, string $logFile): JsonResponse
    {
        $this->authorizeView();

        $validated = $request->validate(['before' => ['nullable', 'integer', 'min:0']]);
        $page = LogFiles::entries($this->path($logFile), isset($validated['before']) ? (int) $validated['before'] : null);

        return response()->json([
            'data' => $page['entries'],
            'next' => $page['next'],
        ]);
    }

    public function download(string $logFile): BinaryFileResponse
    {
        $this->authorizeView();

        return response()->download($this->path($logFile), $logFile, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(string $logFile): Response
    {
        $this->authorizeView();
        abort_unless(Gate::allows(LogFiles::DELETE_GATE), 403);

        $path = $this->path($logFile);

        abort_unless(@unlink($path), 409, __('admin::ui.logs_delete_failed'));

        return response()->noContent();
    }

    /**
     * Answer 404 while the screen is off, so the routes stay cacheable, and 403 without the view gate.
     */
    private function authorizeView(): void
    {
        abort_unless(LogFiles::isEnabled(), 404);
        abort_unless(Gate::allows(LogFiles::VIEW_GATE), 403);
    }

    private function path(string $logFile): string
    {
        return LogFiles::find($logFile) ?? abort(404);
    }
}
