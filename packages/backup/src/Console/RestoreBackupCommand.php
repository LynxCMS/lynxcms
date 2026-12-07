<?php

declare(strict_types=1);

namespace LynxCms\Backup\Console;

use Illuminate\Console\Command;
use LynxCms\Backup\BackupArchive;
use LynxCms\Backup\BackupStatus;
use LynxCms\Backup\Models\StoredBackup;
use LynxCms\Backup\Restore\BackupRestorer;
use LynxCms\Backup\Restore\CouldNotRestore;
use LynxCms\Backup\Restore\Restoration;
use LynxCms\Core\Support\Value;
use Override;
use Throwable;

/**
 * Restores a backup from the command line only (ADR-0158): a browser session that is stolen must
 * not be able to replace the database. The operator types the database's name, the site goes into
 * maintenance mode, a safety backup is made, the backup replaces the database, and lynx:migrate
 * brings it up to date.
 *
 * @internal
 */
final class RestoreBackupCommand extends Command
{
    /** @var string */
    #[Override]
    protected $signature = 'lynx:backup:restore
        {backup : The id of the backup, as Settings > Backups shows it}
        {--files : Also put back the files the backup holds}';

    /** @var string */
    #[Override]
    protected $description = 'Replace the database with a backup, after a safety backup';

    public function handle(BackupRestorer $restorer, BackupArchive $archive): int
    {
        $backup = StoredBackup::query()->find(Value::int($this->argument('backup')));

        if ($backup === null || $backup->status !== BackupStatus::Done) {
            $this->components->error('There is no finished backup #'.Value::string($this->argument('backup')).'.');

            return self::FAILURE;
        }

        if (! $this->confirmed($archive)) {
            $this->components->warn('Nothing changed.');

            return self::FAILURE;
        }

        return $this->inMaintenance(fn (): int => $this->restore($restorer, $backup));
    }

    /** The operator types the database's name: a file's name for SQLite. */
    private function confirmed(BackupArchive $archive): bool
    {
        $database = Value::string(config("database.connections.{$archive->connection()}.database"));
        $name = $archive->driver() === 'sqlite' ? basename($database) : $database;

        return $this->ask("Restoring replaces the database {$name}. Type its name to go on") === $name;
    }

    /**
     * Runs the restore with the site down. A site that was down already stays down, and so does a
     * site whose database a failed restore changed.
     *
     * @param  callable(): int  $restore
     */
    private function inMaintenance(callable $restore): int
    {
        $staysDown = $this->laravel->isDownForMaintenance();

        if (! $staysDown) {
            $this->callSilently('down', ['--retry' => 60]);
        }

        try {
            return $restore();
        } catch (CouldNotRestore $exception) {
            $staysDown = $staysDown || $exception->databaseChanged;

            return $this->failed($exception);
        } catch (Throwable $exception) {
            // Unexpected, so the database may have changed: the site stays down.
            $staysDown = true;

            return $this->failed(new CouldNotRestore("The restore stopped: {$exception->getMessage()}", true, $exception));
        } finally {
            if (! $staysDown) {
                $this->callSilently('up');
            }
        }
    }

    private function restore(BackupRestorer $restorer, StoredBackup $backup): int
    {
        $this->components->info("Restoring backup #{$backup->id}: {$backup->reason}.");
        $restoration = $restorer->restore($backup, (bool) $this->option('files'));
        $this->components->info("The database is restored. Backup #{$restoration->safetyBackup} holds it as it was before.");
        $this->stayDown();
        // Workers hold the old database open, and stop at once while the site is down.
        $this->callSilently('queue:restart');

        $this->migrate($restoration);
        $restorer->finish($restoration);
        $this->callSilently('cache:clear');
        $this->components->info('Restore finished.');

        return self::SUCCESS;
    }

    /** A cache maintenance store in the restored database may have lost the flag with it. */
    private function stayDown(): void
    {
        if (! $this->laravel->isDownForMaintenance()) {
            $this->callSilently('down', ['--retry' => 60]);
        }
    }

    private function migrate(Restoration $restoration): void
    {
        $failure = "lynx:migrate failed after the restore. Backup #{$restoration->safetyBackup} holds the database as it was before.";

        try {
            $status = $this->call('lynx:migrate', ['--force' => true]);
        } catch (Throwable $exception) {
            throw new CouldNotRestore("{$failure} {$exception->getMessage()}", true, $exception);
        }

        if ($status !== self::SUCCESS) {
            throw new CouldNotRestore($failure, true);
        }
    }

    private function failed(CouldNotRestore $exception): int
    {
        report($exception);
        $this->components->error($exception->getMessage());

        if ($exception->databaseChanged) {
            $this->components->warn('The site stays in maintenance mode. Fix the cause, then restore again or run php artisan up.');
        }

        return self::FAILURE;
    }
}
