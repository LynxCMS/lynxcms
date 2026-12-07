<?php

declare(strict_types=1);

namespace LynxCms\Backup\Restore;

/**
 * A backup's zip, unpacked into a private folder: its database file, and its files when asked.
 *
 * @internal
 */
final readonly class ExtractedBackup
{
    /**
     * @param  string  $format  one of BackupArchive's formats: SQLITE_COPY, SQLITE_DUMP or POSTGRES
     * @param  array<string, string>  $files  where each file goes back => where it was unpacked
     */
    public function __construct(public string $folder, public string $database, public string $format, public array $files) {}
}
