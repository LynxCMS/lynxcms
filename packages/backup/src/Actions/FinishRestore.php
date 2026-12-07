<?php

declare(strict_types=1);

namespace LynxCms\Backup\Actions;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use LynxCms\Backup\BackupStatus;
use LynxCms\Contracts\Backups\BackupRestored;
use LynxCms\Core\Actions\Action;
use LynxCms\Core\Actions\Runner\ActionContext;
use LynxCms\Core\Actions\Runner\Input;
use LynxCms\Core\Events\ContentBatchChanged;

/**
 * Records that a backup replaced the database, once lynx:migrate brought it up to date, and
 * reports it: every page may show something else, so caches are cleared. Not a tool:
 * lynx:backup:restore runs it.
 *
 * @internal
 */
final class FinishRestore extends Action
{
    use FindsBackups;

    public static function name(): string
    {
        return 'backup.finish_restore';
    }

    public static function description(): string
    {
        return 'Record that a backup replaced the database.';
    }

    public static function permission(): string
    {
        return 'backup.manage';
    }

    public static function exposedAsTool(): bool
    {
        return false;
    }

    public static function rules(): array
    {
        return [
            'backup' => ['required', 'integer'],
            'safety' => ['required', 'integer'],
        ];
    }

    public static function schema(JsonSchema $schema): array
    {
        return [
            'backup' => $schema->integer()->description('The id of the backup restored.')->required(),
            'safety' => $schema->integer()->description('The id of the backup made before restoring.')->required(),
        ];
    }

    public function handle(Input $input, ActionContext $context): int
    {
        // Spatie's cleanup after the safety backup may have removed the restored backup's zip.
        $restored = $this->backupIn($input->get('backup'), [BackupStatus::Done, BackupStatus::Removed]);
        $safety = $this->backupIn($input->get('safety'), [BackupStatus::Done]);

        $context->changes->updated('backup', $restored->id, "Backup restored: {$restored->reason}");
        $context->event(new BackupRestored($restored->reference(), $safety->reference()));
        $context->event(new ContentBatchChanged(null));

        return $restored->id;
    }
}
