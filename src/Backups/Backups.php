<?php

namespace WebtopUs\Admin\Backups;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Spatie\Backup\BackupDestination\Backup;
use Spatie\Backup\BackupDestination\BackupDestination;
use Throwable;

/**
 * The backups screen, from `admin.backups`: the backups spatie/laravel-backup keeps on its disks, and new ones started on the queue.
 *
 * A backup is only ever found by its disk and file name in that disk's own listing, so a request never names a path.
 * The run in progress and the last failure are kept in the cache, so every web server and queue worker sees them.
 */
final class Backups
{
    /** The gate for opening the screen and downloading backups, and with roles the `backups.view` permission. */
    public const string VIEW_GATE = 'viewAdminBackups';

    /** The gate for starting a backup, and with roles the `backups.create` permission. */
    public const string CREATE_GATE = 'createAdminBackups';

    /** The gate for deleting backups, and with roles the `backups.delete` permission. */
    public const string DELETE_GATE = 'deleteAdminBackups';

    /** The longest a backup may run on the queue, in seconds. A run still marked after this, and ten more minutes, is taken as lost. */
    public const int TIMEOUT = 3600;

    private const string RUN_KEY = 'admin:backups:run';

    private const string FAILURE_KEY = 'admin:backups:failure';

    /**
     * Whether spatie/laravel-backup is installed, which the screen needs.
     */
    public static function isInstalled(): bool
    {
        return class_exists(BackupDestination::class);
    }

    public static function isEnabled(): bool
    {
        return (bool) config('admin.backups.enabled') && self::isInstalled();
    }

    /**
     * What the user may do on the screen, or null when it is off or they may not open it.
     *
     * @return array{create: bool, delete: bool}|null
     */
    public static function abilitiesFor(mixed $user): ?array
    {
        if (! self::isEnabled() || ! Gate::forUser($user)->allows(self::VIEW_GATE)) {
            return null;
        }

        return [
            'create' => Gate::forUser($user)->allows(self::CREATE_GATE),
            'delete' => Gate::forUser($user)->allows(self::DELETE_GATE),
        ];
    }

    /**
     * The folder spatie writes backups into on each disk, `backup.backup.name`.
     */
    public static function name(): string
    {
        $name = config('backup.backup.name');

        return is_string($name) && $name !== '' ? $name : 'laravel-backup';
    }

    /**
     * The disks spatie writes backups to, `backup.backup.destination.disks`.
     *
     * @return list<string>
     */
    public static function disks(): array
    {
        $disks = config('backup.backup.destination.disks');

        return array_values(array_unique(array_filter(is_array($disks) ? $disks : ['local'], fn (mixed $disk): bool => is_string($disk) && $disk !== '')));
    }

    /**
     * Every backup on every disk, newest first, and each disk with whether it could be read.
     *
     * @return array{backups: list<array{disk: string, name: string, size: int, date: string}>, disks: list<array{name: string, reachable: bool}>}
     */
    public static function all(): array
    {
        $backups = [];
        $disks = [];

        foreach (self::disks() as $disk) {
            $destination = BackupDestination::create($disk, self::name());
            $reachable = $destination->connectionError() === null && $destination->isReachable();
            $disks[] = ['name' => $disk, 'reachable' => $reachable];

            if (! $reachable) {
                continue;
            }

            foreach ($destination->backups() as $backup) {
                $backups[] = [
                    'disk' => $disk,
                    'name' => basename($backup->path()),
                    'size' => (int) $backup->sizeInBytes(),
                    'date' => $backup->date()->toIso8601String(),
                ];
            }
        }

        usort($backups, fn (array $first, array $second): int => strcmp($second['date'], $first['date']));

        return ['backups' => $backups, 'disks' => $disks];
    }

    /**
     * The backup with this file name on this disk, from the disk's own listing, or null.
     */
    public static function find(string $disk, string $name): ?Backup
    {
        if (! in_array($disk, self::disks(), true)) {
            return null;
        }

        foreach (BackupDestination::create($disk, self::name())->backups() as $backup) {
            if (basename($backup->path()) === $name) {
                return $backup;
            }
        }

        return null;
    }

    /**
     * Mark a backup as running and put it on the queue. False when one is already running, so two never run at once.
     */
    public static function start(BackupContents $contents, string $startedBy): bool
    {
        $run = ['contents' => $contents->value, 'started_by' => $startedBy, 'started_at' => CarbonImmutable::now()->toIso8601String()];

        if (! Cache::add(self::RUN_KEY, $run, self::TIMEOUT + 600)) {
            return false;
        }

        Cache::forget(self::FAILURE_KEY);

        $job = new RunBackup($contents);
        $connection = config('admin.backups.connection');
        $queue = config('admin.backups.queue');

        try {
            dispatch($job->onConnection(is_string($connection) && $connection !== '' ? $connection : null)
                ->onQueue(is_string($queue) && $queue !== '' ? $queue : null));
        } catch (Throwable $exception) {
            // Nothing was queued, so nothing will clear the mark.
            Cache::forget(self::RUN_KEY);

            throw $exception;
        }

        return true;
    }

    /**
     * The backup running now, or null.
     *
     * @return array{contents: string, started_by: string, started_at: string}|null
     */
    public static function running(): ?array
    {
        $run = Cache::get(self::RUN_KEY);

        return is_array($run) && isset($run['contents'], $run['started_by'], $run['started_at']) ? $run : null;
    }

    /**
     * The last backup that failed, until another one starts, or null.
     *
     * @return array{contents: string, failed_at: string}|null
     */
    public static function lastFailure(): ?array
    {
        $failure = Cache::get(self::FAILURE_KEY);

        return is_array($failure) && isset($failure['contents'], $failure['failed_at']) ? $failure : null;
    }

    /**
     * End the run in progress, and remember it when it failed.
     */
    public static function finish(BackupContents $contents, bool $failed): void
    {
        if ($failed) {
            Cache::put(self::FAILURE_KEY, ['contents' => $contents->value, 'failed_at' => CarbonImmutable::now()->toIso8601String()], 604800);
        }

        Cache::forget(self::RUN_KEY);
    }

    /**
     * Delete a backup. False when the disk refused.
     */
    public static function delete(Backup $backup): bool
    {
        try {
            $backup->delete();
        } catch (Throwable) {
            return false;
        }

        return ! $backup->exists();
    }
}
