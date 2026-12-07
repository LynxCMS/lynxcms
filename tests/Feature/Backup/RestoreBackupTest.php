<?php

declare(strict_types=1);

use Illuminate\Foundation\Events\MaintenanceModeDisabled;
use Illuminate\Foundation\Events\MaintenanceModeEnabled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use LynxCms\Backup\BackupStatus;
use LynxCms\Backup\Models\StoredBackup;
use LynxCms\Contracts\Backups\BackupRestored;
use LynxCms\Contracts\Backups\DatabaseBackups;
use LynxCms\Core\Events\ContentBatchChanged;

/*
 * lynx:backup:restore (ADR-0158): the operator types the database's name, the site goes into
 * maintenance mode, a safety backup is made, and the backup replaces the database.
 */

beforeEach(function (): void {
    installLynx();
    $this->database = backupSite();
    config([
        'app.maintenance.driver' => 'cache',
        'app.maintenance.store' => 'maintenance',
        'cache.stores.maintenance' => ['driver' => 'array'],
    ]);
    $this->backup = app(DatabaseBackups::class)->create('Before the upgrade');
    DB::connection('backup_site')->table('notes')->where('body', 'two')->delete();
});

it('restores an SQLite copy', function (): void {
    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertSuccessful();

    expect(notesIn($this->database))->toBe(3)
        ->and(DB::connection('backup_site')->table('notes')->count())->toBe(3);
});

it('changes nothing unless the database name is typed', function (): void {
    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'yes')
        ->assertFailed();

    expect(notesIn($this->database))->toBe(2)
        ->and(StoredBackup::query()->count())->toBe(1);
});

it('refuses a backup that does not exist or did not finish', function (): void {
    StoredBackup::query()->create(['reason' => 'Nightly', 'actor' => 'cli', 'status' => BackupStatus::Failed, 'error' => 'Disk full']);

    $this->artisan('lynx:backup:restore', ['backup' => 999])->assertFailed();
    $this->artisan('lynx:backup:restore', ['backup' => StoredBackup::query()->max('id')])->assertFailed();

    expect(notesIn($this->database))->toBe(2);
});

it('makes a safety backup of the database it replaces', function (): void {
    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertSuccessful();

    $safety = StoredBackup::query()->where('reason', "Before restoring backup #{$this->backup->id}")->sole();
    $files = backupContents((string) $safety->path);

    expect($safety->status)->toBe(BackupStatus::Done)
        ->and(notesIn($files['db-dumps/sqlitecopy-backup_site.sqlite']))->toBe(2);
});

it('restores in maintenance mode and brings the site back up', function (): void {
    Event::fake([MaintenanceModeEnabled::class, MaintenanceModeDisabled::class]);

    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertSuccessful();

    Event::assertDispatched(MaintenanceModeEnabled::class);
    Event::assertDispatched(MaintenanceModeDisabled::class);
    expect(app()->isDownForMaintenance())->toBeFalse();
});

it('leaves a site that was already down in maintenance mode', function (): void {
    $this->artisan('down')->assertSuccessful();

    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertSuccessful();

    expect(app()->isDownForMaintenance())->toBeTrue();
});

it('removes the write-ahead log of the database it replaces', function (): void {
    file_put_contents($this->database.'-wal', 'stale');
    file_put_contents($this->database.'-shm', 'stale');

    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertSuccessful();

    expect(file_exists($this->database.'-wal'))->toBeFalse()
        ->and(file_exists($this->database.'-shm'))->toBeFalse();
});

it('reports the restore so caches are cleared', function (): void {
    Event::fake([BackupRestored::class, ContentBatchChanged::class]);

    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertSuccessful();

    $safety = StoredBackup::query()->latest('id')->firstOrFail();
    Event::assertDispatched(BackupRestored::class, fn (BackupRestored $event): bool => $event->backup->id === $this->backup->id && $event->safetyBackup->id === $safety->id);
    Event::assertDispatched(ContentBatchChanged::class, fn (ContentBatchChanged $event): bool => $event->affectedPages() === null);
});

it('keeps the database and brings the site up when the backup cannot be read', function (): void {
    corruptBackupDatabase((string) $this->backup->path, 'db-dumps/sqlitecopy-backup_site.sqlite');

    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertFailed();

    expect(notesIn($this->database))->toBe(2)
        ->and(app()->isDownForMaintenance())->toBeFalse();
});

it('refuses an archive with a path that leaves its folder', function (): void {
    addToBackup((string) $this->backup->path, '../escaped.txt', 'outside');

    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertFailed();

    expect(notesIn($this->database))->toBe(2)
        ->and(file_exists(storage_path('escaped.txt')))->toBeFalse();
});

it('restores an SQLite dump', function (): void {
    config(['lynx-backup.sqlite_format' => 'dump']);
    $dump = app(DatabaseBackups::class)->create('Nightly');
    DB::connection('backup_site')->table('notes')->delete();

    $this->artisan('lynx:backup:restore', ['backup' => $dump->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertSuccessful();

    expect(notesIn($this->database))->toBe(2);
})->skip(fn (): bool => ! Process::run('sqlite3 --version')->successful(), 'sqlite3 is not installed.');
