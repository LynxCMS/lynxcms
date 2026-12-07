<?php

declare(strict_types=1);

namespace LynxCms\Backup\Restore;

/**
 * A restore between replacing the database and recording it: the backup restored, the safety
 * backup made before, and the list of backups from before the restore.
 *
 * @internal
 */
final readonly class Restoration
{
    /**
     * @param  list<array<string, mixed>>  $backups
     */
    public function __construct(public int $backup, public int $safetyBackup, public array $backups) {}

    /** @return array<string, mixed> a backup's row from the list */
    public function row(int $id): array
    {
        foreach ($this->backups as $row) {
            if (($row['id'] ?? null) == $id) {
                return $row;
            }
        }

        throw new CouldNotRestore("Backup #{$id} is not in the list of backups.", true);
    }
}
