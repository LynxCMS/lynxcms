<?php

declare(strict_types=1);

namespace LynxCms\Backup\Restore;

use LynxCms\Backup\BackupArchive;
use LynxCms\Core\Support\Value;

/**
 * Where the files of a backup go back. Spatie stores each file under its absolute path without the
 * leading slash, and a file goes back only inside a folder lynx-backup.files names. The live
 * SQLite database never goes back this way: the restore has just replaced it.
 *
 * @internal
 */
final readonly class FileTargets
{
    public function __construct(private BackupArchive $archive) {}

    /**
     * @param  list<string>  $entries  names inside the zip
     * @return array<string, string> name inside the zip => absolute path
     */
    public function map(array $entries): array
    {
        $folders = $this->folders();
        $database = $this->databaseFiles();
        $targets = [];

        foreach ($entries as $entry) {
            $target = '/'.ltrim(str_replace('\\', '/', $entry), '/');

            if (in_array($target, $database, true)) {
                continue;
            }

            if (! array_any($folders, fn (string $folder): bool => str_starts_with($target, $folder.'/'))) {
                throw new CouldNotRestore("The backup holds {$target}, outside the folders lynx-backup.files names. Nothing changed.");
            }

            $targets[$entry] = $target;
        }

        return $targets;
    }

    /**
     * The live SQLite database and the files SQLite keeps beside it.
     *
     * @return list<string>
     */
    private function databaseFiles(): array
    {
        if ($this->archive->driver() !== 'sqlite') {
            return [];
        }

        $database = Value::string(config("database.connections.{$this->archive->connection()}.database"));
        $real = (string) realpath($database);

        return array_merge(...array_map(fn (string $file): array => [$file, $file.'-wal', $file.'-shm', $file.'-journal'], array_values(array_unique(array_filter([$database, $real])))));
    }

    /**
     * The backed-up folders, as configured and with their links resolved.
     *
     * @return list<string>
     */
    private function folders(): array
    {
        $folders = [];

        foreach (Value::strings(config('lynx-backup.files')) as $folder) {
            $folders[] = rtrim($folder, '/');
            $folders[] = rtrim((string) realpath($folder), '/');
        }

        return array_values(array_unique(array_filter($folders)));
    }
}
