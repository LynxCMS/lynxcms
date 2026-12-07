<?php

declare(strict_types=1);

namespace LynxCms\Backup\Actions;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Connection;
use LynxCms\Backup\BackupTables;
use LynxCms\Backup\Models\StoredBackup;
use LynxCms\Core\Actions\Action;
use LynxCms\Core\Actions\Runner\ActionContext;
use LynxCms\Core\Actions\Runner\Input;
use LynxCms\Core\Support\Value;

/**
 * Writes back the list of backups after a restore. The restored database lists the backups as
 * they were when its backup was made; the list from before the restore keeps the safety backup
 * and later backups restorable. Runs before lynx:migrate, so it writes only the columns the
 * restored table has. Not a tool, and not in the activity log: backup.finish_restore records the
 * restore.
 *
 * @internal
 */
final class WriteBackBackupList extends Action
{
    /** Rows written per insert, well under the bound parameters SQLite and PostgreSQL accept. */
    private const int CHUNK = 50;

    public static function name(): string
    {
        return 'backup.write_back_list';
    }

    public static function description(): string
    {
        return 'Write back the list of backups from before a restore.';
    }

    public static function permission(): string
    {
        return 'backup.manage';
    }

    public static function exposedAsTool(): bool
    {
        return false;
    }

    public static function logsActivity(): bool
    {
        return false;
    }

    public static function rules(): array
    {
        return [
            'backups' => ['present', 'array'],
            'backups.*.id' => ['required', 'integer'],
        ];
    }

    public static function schema(JsonSchema $schema): array
    {
        return [
            'backups' => $schema->array()->description('The rows of the backups table from before the restore.')->required(),
        ];
    }

    public function handle(Input $input, ActionContext $context): int
    {
        $connection = new StoredBackup()->getConnection();
        $columns = array_flip($connection->getSchemaBuilder()->getColumnListing(BackupTables::BACKUPS));
        $rows = array_map(fn (mixed $row): array => array_intersect_key(Value::map($row), $columns), Value::list($input->get('backups')));

        StoredBackup::query()->delete();

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            StoredBackup::query()->insert($chunk);
        }

        $this->advanceSequence($connection);

        return count($rows);
    }

    /** PostgreSQL's sequence does not follow ids inserted by hand, as SQLite's does. */
    private function advanceSequence(Connection $connection): void
    {
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $highest = max(1, Value::int(StoredBackup::query()->max('id')));
        $connection->statement("select setval(pg_get_serial_sequence(?, 'id'), ?)", [$connection->getTablePrefix().BackupTables::BACKUPS, $highest]);
    }
}
