<?php

declare(strict_types=1);

namespace LynxCms\Backup\Restore;

use Illuminate\Support\Facades\DB;
use LynxCms\Backup\BackupArchive;
use LynxCms\Backup\DumpBinaries;
use LynxCms\Core\Support\Value;
use PDO;
use PDOException;
use Throwable;
use Wnx\LaravelBackupRestore\DbImporter\DbImporter;
use Wnx\LaravelBackupRestore\DbImporter\Support\SqliteStatementReader;
use Wnx\LaravelBackupRestore\DbImporterFactory;

/**
 * Replaces a connection's database with a backup's. SQLite is rebuilt beside the live file, checked
 * and swapped in, so a failure leaves the live file as it was. PostgreSQL is emptied, then psql
 * imports the dump through wnx/laravel-backup-restore.
 *
 * @internal
 */
final readonly class DatabaseRestore
{
    /** What SQLite keeps beside a database file, and must not outlive it. */
    private const array SQLITE_COMPANIONS = ['-wal', '-shm', '-journal'];

    /** The formats each driver restores. */
    private const array FORMATS = [
        'sqlite' => [BackupArchive::SQLITE_COPY, BackupArchive::SQLITE_DUMP],
        'pgsql' => [BackupArchive::POSTGRES],
    ];

    /** SQL that reaches past the database being built: ATTACH writes any file the user can write. */
    private const string OUTSIDE_STATEMENT = '/^(\s|--[^\n]*\n|\/\*.*?\*\/)*(attach|detach|vacuum)\b/is';

    public function __construct(private DumpBinaries $binaries) {}

    public function restore(ExtractedBackup $backup, string $connection): void
    {
        $driver = Value::string(config("database.connections.{$connection}.driver"));

        if (! in_array($backup->format, self::FORMATS[$driver] ?? [], true)) {
            throw new CouldNotRestore("The backup holds a {$backup->format} database, which a {$driver} connection cannot take. Nothing changed.");
        }

        $driver === 'sqlite' ? $this->restoreSqlite($backup, $connection) : $this->restorePostgres($backup, $connection);
        DB::purge($connection);
    }

    private function restoreSqlite(ExtractedBackup $backup, string $connection): void
    {
        $target = Value::string(config("database.connections.{$connection}.database"));

        if ($target === '' || $target === ':memory:' || ! is_file($target)) {
            throw new CouldNotRestore("The database file {$target} does not exist. Nothing changed.");
        }

        $temporary = $this->temporaryBeside($target);

        try {
            $file = $backup->format === BackupArchive::SQLITE_COPY ? $backup->database : $this->importIntoNewFile($backup, $connection);
            $this->check($file);
            // Writes the log into the file, so removing the log below loses nothing if the swap fails.
            DB::connection($connection)->statement('pragma wal_checkpoint(truncate)');
            DB::purge($connection);
            $this->replace($target, $file, $temporary);
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /**
     * The file the backup is copied into before the swap, readable by no one else, with the live
     * file's owner and group, so the web server can still write to the database after the restore.
     */
    private function temporaryBeside(string $target): string
    {
        $temporary = $target.'.restoring';
        touch($temporary);
        chmod($temporary, 0600);

        try {
            $this->matchOwner($temporary, $target);
        } catch (Throwable $exception) {
            unlink($temporary);

            throw new CouldNotRestore("{$target} belongs to another user or group. Run the restore as its owner, or as root. Nothing changed.", previous: $exception);
        }

        return $temporary;
    }

    private function matchOwner(string $file, string $target): void
    {
        if (filegroup($file) !== filegroup($target) && ! chgrp($file, (int) filegroup($target))) {
            throw new CouldNotRestore("chgrp failed on {$file}.");
        }

        if (fileowner($file) !== fileowner($target) && ! chown($file, (int) fileowner($target))) {
            throw new CouldNotRestore("chown failed on {$file}.");
        }
    }

    private function importIntoNewFile(ExtractedBackup $backup, string $connection): string
    {
        $this->guardDump($backup->database);
        $file = $backup->folder.'/restored.sqlite';
        $this->import(DbImporterFactory::importerForConnection($connection)->setDbName($file), $backup->database, databaseChanged: false);

        return $file;
    }

    private function guardDump(string $dump): void
    {
        $stream = fopen($dump, 'rb');

        if ($stream === false) {
            throw new CouldNotRestore("{$dump} could not be read. Nothing changed.");
        }

        foreach (new SqliteStatementReader()->pipe($stream) as $statement) {
            if (preg_match(self::OUTSIDE_STATEMENT, $statement) === 1) {
                throw new CouldNotRestore('The backup\'s SQL attaches, detaches or vacuums a database, which a dump never does. Nothing changed.');
            }
        }
    }

    private function check(string $file): void
    {
        try {
            $statement = new PDO('sqlite:'.$file, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION])->query('pragma quick_check');
            $result = $statement === false ? 'no answer' : $statement->fetchColumn();
        } catch (PDOException $exception) {
            $result = $exception->getMessage();
        }

        if ($result !== 'ok') {
            throw new CouldNotRestore('The backup\'s database is damaged ('.Value::string($result).'). Nothing changed.');
        }
    }

    /** Swaps the file in with a rename, which never leaves half a database, and keeps the live file's mode. */
    private function replace(string $target, string $file, string $temporary): void
    {
        $mode = fileperms($target) & 0777;

        if (! copy($file, $temporary)) {
            throw new CouldNotRestore("{$temporary} could not be written. Nothing changed.");
        }

        foreach (self::SQLITE_COMPANIONS as $suffix) {
            if (is_file($target.$suffix)) {
                unlink($target.$suffix);
            }
        }

        if (! rename($temporary, $target)) {
            throw new CouldNotRestore("{$temporary} could not replace {$target}.", true);
        }

        chmod($target, $mode);
    }

    private function restorePostgres(ExtractedBackup $backup, string $connection): void
    {
        if (! $this->binaries->has('psql')) {
            throw new CouldNotRestore('psql is not installed, and restoring PostgreSQL needs it. Nothing changed.');
        }

        try {
            $schema = DB::connection($connection)->getSchemaBuilder();
            $schema->dropAllViews();
            $schema->dropAllTables();
            $schema->dropAllTypes();
        } catch (Throwable $exception) {
            throw new CouldNotRestore("Emptying the database failed: {$exception->getMessage()}", true, $exception);
        }

        $this->import(DbImporterFactory::importerForConnection($connection), $backup->database, databaseChanged: true);
    }

    private function import(DbImporter $importer, string $dump, bool $databaseChanged): void
    {
        try {
            $importer->importFromFile($dump);
        } catch (Throwable $exception) {
            $nothingChanged = $databaseChanged ? '' : ' Nothing changed.';

            throw new CouldNotRestore("Importing the backup failed: {$exception->getMessage()}{$nothingChanged}", $databaseChanged, $exception);
        }
    }
}
