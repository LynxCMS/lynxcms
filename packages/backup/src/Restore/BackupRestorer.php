<?php

declare(strict_types=1);

namespace LynxCms\Backup\Restore;

use Illuminate\Support\Facades\File;
use LynxCms\Backup\Actions\FinishRestore;
use LynxCms\Backup\Actions\WriteBackBackupList;
use LynxCms\Backup\BackupArchive;
use LynxCms\Backup\Models\StoredBackup;
use LynxCms\Contracts\Backups\BackupReference;
use LynxCms\Contracts\Backups\CouldNotBackUp;
use LynxCms\Contracts\Backups\DatabaseBackups;
use LynxCms\Core\Actions\Runner\ActionRunner;
use Throwable;

/**
 * Restores a backup (ADR-0158): unpacks and checks it, makes a safety backup, replaces the database
 * and writes back the list of backups, then puts back the files when asked. A restore that fails
 * while replacing the database puts the safety backup back. lynx:backup:restore runs lynx:migrate
 * between restore() and finish().
 *
 * @internal
 */
final readonly class BackupRestorer
{
    public function __construct(
        private DatabaseBackups $backups,
        private BackupExtractor $extractor,
        private DatabaseRestore $database,
        private BackupArchive $archive,
        private ActionRunner $runner,
    ) {}

    public function restore(StoredBackup $backup, bool $withFiles): Restoration
    {
        $extracted = $this->extractor->extract($backup, $withFiles);

        try {
            $restoration = new Restoration($backup->id, $this->safetyBackup($backup)->id, $this->backupList());
            $this->replaceDatabase($extracted, $restoration);
            $this->restoreFiles($extracted);
        } finally {
            $this->extractor->cleanUp($extracted);
        }

        return $restoration;
    }

    public function finish(Restoration $restoration): void
    {
        try {
            $this->runner->run(FinishRestore::class, ['backup' => $restoration->backup, 'safety' => $restoration->safetyBackup]);
        } catch (Throwable $exception) {
            throw new CouldNotRestore("The database was restored, but recording it failed: {$exception->getMessage()}", true, $exception);
        }
    }

    private function safetyBackup(StoredBackup $backup): BackupReference
    {
        try {
            return $this->backups->create("Before restoring backup #{$backup->id}");
        } catch (CouldNotBackUp $exception) {
            throw new CouldNotRestore("The safety backup failed, so nothing changed: {$exception->getMessage()}", previous: $exception);
        }
    }

    private function replaceDatabase(ExtractedBackup $extracted, Restoration $restoration): void
    {
        try {
            $this->database->restore($extracted, $this->archive->connection());
            $this->writeBackList($restoration);
        } catch (Throwable $exception) {
            // Anything but a CouldNotRestore is unexpected, so the database may have changed.
            $failure = $exception instanceof CouldNotRestore ? $exception : new CouldNotRestore("The restore stopped: {$exception->getMessage()}", true, $exception);

            if ($failure->databaseChanged) {
                $this->rollBack($restoration, $failure);
            }

            throw $failure;
        }
    }

    /** Puts the safety backup back after a restore that failed halfway. Its row may be gone with the tables. */
    private function rollBack(Restoration $restoration, CouldNotRestore $failure): never
    {
        try {
            $extracted = $this->extractor->extract(new StoredBackup()->setRawAttributes($restoration->row($restoration->safetyBackup), true), false);

            try {
                $this->database->restore($extracted, $this->archive->connection());
            } finally {
                $this->extractor->cleanUp($extracted);
            }

            $this->writeBackList($restoration);
        } catch (Throwable $exception) {
            throw new CouldNotRestore("{$failure->getMessage()} Putting back backup #{$restoration->safetyBackup} failed too: {$exception->getMessage()}", true, $failure);
        }

        throw new CouldNotRestore("{$failure->getMessage()} The database is back as it was.", false, $failure);
    }

    private function writeBackList(Restoration $restoration): void
    {
        $this->runner->flushCaches();
        $this->runner->run(WriteBackBackupList::class, ['backups' => $restoration->backups]);
    }

    /**
     * The list of backups as it is now, which the restored database's list is older than.
     *
     * @return list<array<string, mixed>>
     */
    private function backupList(): array
    {
        return array_values(StoredBackup::query()->orderBy('id')->get()->map(fn (StoredBackup $backup): array => $backup->getAttributes())->all());
    }

    private function restoreFiles(ExtractedBackup $backup): void
    {
        foreach ($backup->files as $target => $unpacked) {
            File::ensureDirectoryExists(dirname($target));

            if (! copy($unpacked, $target)) {
                throw new CouldNotRestore("{$target} could not be written. The database is restored; other files may be too.", true);
            }
        }
    }
}
