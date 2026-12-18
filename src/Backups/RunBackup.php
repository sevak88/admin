<?php

namespace WebtopUs\Admin\Backups;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs spatie's backup:run for a backup an admin started, then clears the running mark.
 *
 * The command's own output can name database users and hosts, so it goes to the log, never to the admin.
 */
final class RunBackup implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** A failed backup is not tried again by the queue. spatie retries by itself when `backup.backup.tries` asks for it. */
    public int $tries = 1;

    public int $timeout = Backups::TIMEOUT;

    public function __construct(public readonly BackupContents $contents) {}

    public function handle(): void
    {
        $failed = true;

        try {
            $exitCode = Artisan::call('backup:run', $this->contents->commandOptions());
            $failed = $exitCode !== 0;

            if ($failed) {
                Log::error('The backup started from the admin failed.', ['contents' => $this->contents->value, 'output' => trim(Artisan::output())]);
            }
        } catch (Throwable $exception) {
            Log::error('The backup started from the admin failed.', ['contents' => $this->contents->value, 'exception' => $exception]);
        } finally {
            Backups::finish($this->contents, $failed);
        }
    }

    /**
     * Called when the worker gives up on the job, such as after a timeout, so the screen stops showing it as running.
     */
    public function failed(?Throwable $exception): void
    {
        Backups::finish($this->contents, true);
    }
}
