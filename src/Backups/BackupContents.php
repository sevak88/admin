<?php

namespace WebtopUs\Admin\Backups;

/**
 * What a new backup holds, chosen when an admin starts one.
 */
enum BackupContents: string
{
    case Full = 'full';
    case Database = 'database';
    case Files = 'files';

    public function label(): string
    {
        return __("admin::ui.backups_contents_{$this->value}");
    }

    /**
     * The options of spatie's backup:run for these contents. Notifications are sent as the host configured them.
     *
     * @return array<string, bool>
     */
    public function commandOptions(): array
    {
        return match ($this) {
            self::Full => [],
            self::Database => ['--only-db' => true],
            self::Files => ['--only-files' => true],
        };
    }
}
