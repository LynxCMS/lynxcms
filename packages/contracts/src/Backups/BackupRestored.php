<?php

declare(strict_types=1);

namespace LynxCms\Contracts\Backups;

/**
 * Fired when a backup replaced the database, after lynx:migrate brought it up to date. The safety
 * backup holds the database as it was before.
 *
 * @api
 */
final readonly class BackupRestored
{
    public function __construct(public BackupReference $backup, public BackupReference $safetyBackup) {}
}
