<?php

declare(strict_types=1);

namespace LynxCms\Backup\Restore;

use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use LynxCms\Backup\BackupArchive;
use LynxCms\Backup\Models\StoredBackup;
use LynxCms\Core\Support\Value;
use Throwable;
use ZipArchive;

/**
 * Unpacks a backup's zip into a private folder inside the backup's temporary directory, which
 * backups leave out. Every name in the zip is checked before anything is written.
 *
 * @internal
 */
final readonly class BackupExtractor
{
    private const string DUMPS = 'db-dumps/';

    /** The start of each dump's name, as Spatie writes it, for each format. */
    private const array FORMATS = [
        'sqlitecopy-' => BackupArchive::SQLITE_COPY,
        'sqlite-' => BackupArchive::SQLITE_DUMP,
        'postgresql-' => BackupArchive::POSTGRES,
    ];

    public function __construct(private Filesystems $filesystems, private BackupArchive $archive, private FileTargets $targets) {}

    public function extract(StoredBackup $backup, bool $withFiles): ExtractedBackup
    {
        $folder = $this->archive->temporaryDirectory().'/restore-'.$backup->id.'-'.Str::lower(Str::random(8));
        File::ensureDirectoryExists($folder, 0700);

        try {
            return $this->unpack($this->open($this->download($backup, $folder)), $folder, $withFiles);
        } catch (Throwable $exception) {
            File::deleteDirectory($folder);

            throw $exception instanceof CouldNotRestore ? $exception : new CouldNotRestore("The backup could not be read: {$exception->getMessage()}", previous: $exception);
        }
    }

    public function cleanUp(ExtractedBackup $backup): void
    {
        File::deleteDirectory($backup->folder);
    }

    private function unpack(ZipArchive $zip, string $folder, bool $withFiles): ExtractedBackup
    {
        try {
            $entries = $this->entries($zip);
            $database = $this->databaseEntry($entries);
            $files = $withFiles ? $this->targets->map(array_values(array_diff($entries, [$database]))) : [];
            $format = $this->format($database);
            $this->write($zip, $database, $databaseFile = $folder.'/database.'.($format === BackupArchive::SQLITE_COPY ? 'sqlite' : 'sql'));
            $unpacked = [];

            foreach (array_keys($files) as $number => $entry) {
                $this->write($zip, $entry, $unpacked[$files[$entry]] = $folder.'/files/'.$number);
            }

            return new ExtractedBackup($folder, $databaseFile, $format, $unpacked);
        } finally {
            $zip->close();
        }
    }

    /** The format, from the dump's name; a site may have changed formats since the backup. */
    private function format(string $entry): string
    {
        foreach (self::FORMATS as $prefix => $format) {
            if (str_starts_with(basename($entry), $prefix)) {
                return $format;
            }
        }

        throw new CouldNotRestore("The backup's database {$entry} is in no format Lynx restores. Nothing changed.");
    }

    /** Copies the zip from the first of its disks that has it. */
    private function download(StoredBackup $backup, string $folder): string
    {
        $path = (string) $backup->path;

        foreach (Value::strings($backup->disks) as $disk) {
            $stream = $this->filesystems->disk($disk)->readStream($path);

            if (is_resource($stream)) {
                $this->copy($stream, $folder.'/backup.zip');

                return $folder.'/backup.zip';
            }
        }

        throw new CouldNotRestore("Backup #{$backup->id} is on none of its disks. Nothing changed.");
    }

    private function open(string $file): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new CouldNotRestore('The backup is not a zip file. Nothing changed.');
        }

        $password = Value::string(config('lynx-backup.password'));

        if ($password !== '') {
            $zip->setPassword($password);
        }

        return $zip;
    }

    /**
     * The names of the files in the zip. A name that is absolute or climbs out of its folder stops
     * the restore, and so does a file without encryption in a backup made with a password: the
     * password is what shows the backup was made by this site.
     *
     * @return list<string>
     */
    private function entries(ZipArchive $zip): array
    {
        $entries = [];
        $encrypted = Value::string(config('lynx-backup.password')) !== '';

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            $this->guardName($name);

            if (str_ends_with($name, '/')) {
                continue;
            }

            if ($encrypted && ($zip->statIndex($index)['encryption_method'] ?? ZipArchive::EM_NONE) === ZipArchive::EM_NONE) {
                throw new CouldNotRestore("{$name} in the backup has no password, though LYNX_BACKUP_PASSWORD is set. Nothing changed.");
            }

            $entries[] = $name;
        }

        return $entries;
    }

    private function guardName(string $name): void
    {
        $normalized = str_replace('\\', '/', $name);

        if (str_contains($name, "\0") || str_starts_with($normalized, '/') || preg_match('/^[A-Za-z]:/', $normalized) === 1 || in_array('..', explode('/', $normalized), true)) {
            throw new CouldNotRestore("The backup holds a file named {$name}, which would land outside its folder. Nothing changed.");
        }
    }

    /** @param  list<string>  $entries */
    private function databaseEntry(array $entries): string
    {
        $dumps = array_values(array_filter($entries, fn (string $entry): bool => str_starts_with($entry, self::DUMPS)));

        if (count($dumps) !== 1) {
            throw new CouldNotRestore('The backup must hold one database, and holds '.count($dumps).'. Nothing changed.');
        }

        return $dumps[0];
    }

    private function write(ZipArchive $zip, string $entry, string $target): void
    {
        $stream = @$zip->getStream($entry);

        if (! is_resource($stream)) {
            throw new CouldNotRestore("{$entry} could not be read from the backup. If the backup has a password, LYNX_BACKUP_PASSWORD must be the one it was made with. Nothing changed.");
        }

        File::ensureDirectoryExists(dirname($target), 0700);
        $this->copy($stream, $target);
    }

    /** @param  resource  $source */
    private function copy($source, string $target): void
    {
        $destination = fopen($target, 'wb');

        if ($destination === false) {
            fclose($source);

            throw new CouldNotRestore("{$target} could not be written. Nothing changed.");
        }

        // The database is plain text once it is out of the zip: only this user may read it.
        chmod($target, 0600);

        try {
            if (stream_copy_to_stream($source, $destination) === false) {
                throw new CouldNotRestore("{$target} could not be written. Nothing changed.");
            }
        } finally {
            fclose($source);
            fclose($destination);
        }
    }
}
