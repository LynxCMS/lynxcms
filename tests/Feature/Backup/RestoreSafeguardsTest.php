<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use LynxCms\Backup\Restore\FileTargets;
use LynxCms\Contracts\Backups\DatabaseBackups;

/*
 * What lynx:backup:restore refuses, and what it does when a step fails after the database
 * changed: the site stays in maintenance mode.
 */

beforeEach(function (): void {
    installLynx();
    $this->database = backupSite();
    config([
        'app.maintenance.driver' => 'cache',
        'app.maintenance.store' => 'maintenance',
        'cache.stores.maintenance' => ['driver' => 'array'],
    ]);
});

function restoreBackup(int $id): PendingCommand
{
    return test()->artisan('lynx:backup:restore', ['backup' => $id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite');
}

it('keeps the site down when a step fails after the database changed', function (): void {
    $backup = app(DatabaseBackups::class)->create('Nightly');
    Artisan::command('lynx:migrate {--force}', fn (): never => throw new RuntimeException('Migration broke'));

    restoreBackup($backup->id)->assertFailed();

    expect(app()->isDownForMaintenance())->toBeTrue();
});

it('restores a backup made with a password', function (): void {
    config(['lynx-backup.password' => 'secret words']);
    $backup = app(DatabaseBackups::class)->create('Nightly');
    DB::connection('backup_site')->table('notes')->delete();

    restoreBackup($backup->id)->assertSuccessful();

    expect(notesIn($this->database))->toBe(3);
});

it('refuses an unencrypted database in a backup made with a password', function (): void {
    config(['lynx-backup.password' => 'secret words']);
    $backup = app(DatabaseBackups::class)->create('Nightly');
    copy($this->database, $copy = testingPath('backup').'/other.sqlite');
    DB::connection('backup_site')->table('notes')->delete();
    replaceBackupDatabase($backup->path, 'db-dumps/sqlitecopy-backup_site.sqlite', (string) file_get_contents($copy));

    restoreBackup($backup->id)->assertFailed();

    expect(notesIn($this->database))->toBe(0);
});

it('refuses a database dumped from another driver', function (): void {
    $backup = app(DatabaseBackups::class)->create('Nightly');
    replaceBackupDatabase($backup->path, 'db-dumps/postgresql-backup_site.sql', 'create table notes (id integer);');

    restoreBackup($backup->id)->assertFailed();

    expect(notesIn($this->database))->toBe(3);
});

it('refuses an SQLite dump that attaches another file', function (): void {
    $backup = app(DatabaseBackups::class)->create('Nightly');
    $target = testingPath('backup').'/written.php';
    replaceBackupDatabase($backup->path, 'db-dumps/sqlite-backup_site.sql', "ATTACH DATABASE '{$target}' AS other;\ncreate table other.x (body text);");

    restoreBackup($backup->id)->assertFailed();

    expect(file_exists($target))->toBeFalse()
        ->and(notesIn($this->database))->toBe(3);
});

it('never puts back the live database file with the files', function (): void {
    config(['lynx-backup.files' => [dirname($this->database)]]);
    $entries = [ltrim($this->database, '/'), ltrim($this->database.'-wal', '/'), ltrim(dirname($this->database).'/upload.txt', '/')];

    expect(array_values(app(FileTargets::class)->map($entries)))->toBe([dirname($this->database).'/upload.txt']);
});
