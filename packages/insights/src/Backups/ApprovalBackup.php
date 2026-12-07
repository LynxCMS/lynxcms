<?php

declare(strict_types=1);

namespace LynxCms\Insights\Backups;

use LynxCms\Contracts\Backups\BackupReference;
use LynxCms\Insights\PlanSteps;

/**
 * The database backup before an approval, kept on the insight beside its steps: pending while it is
 * made, done with the backup's reference (reused when a recent backup served), or failed with its
 * error like a failed step.
 *
 * @phpstan-type Entry array{status: string, id?: int, disks?: list<string>, path?: string, size?: int, created_at?: string, reused?: bool, error?: string, exception?: string, trace?: string, failed_at?: string}
 *
 * @internal
 */
final class ApprovalBackup
{
    /** @return Entry */
    public static function pending(): array
    {
        return ['status' => PlanSteps::PENDING];
    }

    /** @return Entry */
    public static function done(BackupReference $backup, bool $reused = false): array
    {
        return [
            'status' => PlanSteps::DONE,
            'id' => $backup->id,
            'disks' => $backup->disks,
            'path' => $backup->path,
            'size' => $backup->size,
            'created_at' => $backup->createdAt->format(DATE_ATOM),
            'reused' => $reused,
        ];
    }

    /** @return Entry */
    public static function failure(string $error, string $exception, string $trace): array
    {
        $failure = PlanSteps::failure($error, $exception, $trace, 1);
        unset($failure['tries']);

        return $failure;
    }

    /** @param  Entry|null  $backup */
    public static function isPending(?array $backup): bool
    {
        return ($backup['status'] ?? null) === PlanSteps::PENDING;
    }
}
