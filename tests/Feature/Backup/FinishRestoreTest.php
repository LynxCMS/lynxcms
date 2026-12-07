<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use LynxCms\Backup\Actions\FinishRestore;
use LynxCms\Backup\Actions\WriteBackBackupList;
use LynxCms\Backup\BackupStatus;
use LynxCms\Backup\Models\StoredBackup;
use LynxCms\Contracts\Backups\BackupRestored;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Core\Events\ContentBatchChanged;

/*
 * The restored database lists the backups as they were when its backup was made:
 * backup.write_back_list puts back the list from before the restore, and backup.finish_restore
 * records the restore and reports it.
 */

beforeEach(function (): void {
    installLynx();
    $this->restored = StoredBackup::query()->create(['reason' => 'Nightly', 'actor' => 'cli', 'status' => BackupStatus::Done, 'path' => 'backups/a.zip', 'disks' => ['local'], 'size' => 10]);
    $this->safety = StoredBackup::query()->create(['reason' => 'Before restoring', 'actor' => 'cli', 'status' => BackupStatus::Done, 'path' => 'backups/b.zip', 'disks' => ['local'], 'size' => 12]);
    $this->list = StoredBackup::query()->orderBy('id')->get()->map(fn (StoredBackup $backup): array => $backup->getAttributes())->all();
});

it('writes back the list of backups from before the restore', function (): void {
    $this->safety->delete();
    $this->restored->update(['status' => BackupStatus::Running, 'path' => null]);

    lynx()->run(WriteBackBackupList::class, ['backups' => $this->list]);

    expect(StoredBackup::query()->orderBy('id')->get()->map(fn (StoredBackup $backup): array => $backup->getAttributes())->all())->toBe($this->list);
});

it('numbers the next backup after the ones written back', function (): void {
    lynx()->run(WriteBackBackupList::class, ['backups' => [...$this->list, [...$this->list[1], 'id' => 50, 'path' => 'backups/c.zip']]]);

    expect(StoredBackup::query()->create(['reason' => 'Nightly', 'actor' => 'cli', 'status' => BackupStatus::Queued])->id)->toBe(51);
});

it('writes only the columns the restored table has', function (): void {
    lynx()->run(WriteBackBackupList::class, ['backups' => [[...$this->list[0], 'added_later' => 'x']]]);

    expect(StoredBackup::query()->pluck('id')->all())->toBe([$this->restored->id]);
});

it('records the restore and reports it after it commits', function (): void {
    Event::fake([BackupRestored::class, ContentBatchChanged::class]);

    lynx()->run(FinishRestore::class, ['backup' => $this->restored->id, 'safety' => $this->safety->id]);

    Event::assertDispatched(BackupRestored::class, fn (BackupRestored $event): bool => $event->backup->id === $this->restored->id && $event->safetyBackup->id === $this->safety->id);
    Event::assertDispatched(ContentBatchChanged::class, fn (ContentBatchChanged $event): bool => $event->affectedPages() === null);
});

it('refuses to record the restore of a backup that is not listed', function (): void {
    expect(fn (): ActionResult => lynx()->run(FinishRestore::class, ['backup' => 999, 'safety' => $this->safety->id]))
        ->toThrow(ValidationException::class);
});
