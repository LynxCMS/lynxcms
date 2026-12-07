<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use LynxCms\Contracts\Backups\DatabaseBackups;
use LynxCms\Core\Support\Value;

/*
 * A PostgreSQL backup is pg_dump's SQL, restored with psql into a database emptied first. The test
 * backs up a database of its own: the test database runs inside a transaction.
 */

beforeEach(function (): void {
    // The suite's PostgreSQL server, and psql and pg_dump, are needed: SQLite runs skip these tests.
    if (config('database.default') !== 'pgsql' || ! Process::run('psql --version')->successful()) {
        $this->markTestSkipped('Runs in the PostgreSQL suite, with psql and pg_dump installed.');
    }

    installLynx();
    $this->name = Value::string(config('database.connections.pgsql.database')).'_backup';
    config(['database.connections.backup_admin' => config('database.connections.pgsql')]);
    DB::connection('backup_admin')->statement("drop database if exists \"{$this->name}\" with (force)");
    DB::connection('backup_admin')->statement("create database \"{$this->name}\"");
    config([
        'database.connections.backup_site' => [...Value::map(config('database.connections.pgsql')), 'database' => $this->name, 'prefix' => ''],
        'lynx-backup.connection' => 'backup_site',
        'lynx-backup.disks' => ['backups'],
        'backup.backup.temporary_directory' => testingPath('backup').'/temp',
        'app.maintenance.driver' => 'cache',
        'app.maintenance.store' => 'maintenance',
        'cache.stores.maintenance' => ['driver' => 'array'],
    ]);
    Storage::fake('backups');
    DB::connection('backup_site')->statement('create table notes (id serial primary key, body text)');
    DB::connection('backup_site')->table('notes')->insert([['body' => 'one'], ['body' => 'two'], ['body' => 'three']]);
});

afterEach(function (): void {
    if (! property_exists($this, 'name') || $this->name === null) {
        return;
    }

    DB::purge('backup_site');
    DB::connection('backup_admin')->statement("drop database if exists \"{$this->name}\" with (force)");
});

it('restores a PostgreSQL dump into an emptied database', function (): void {
    $backup = app(DatabaseBackups::class)->create('Before the upgrade');
    DB::connection('backup_site')->table('notes')->where('body', 'two')->delete();
    DB::connection('backup_site')->statement('create table added_since (id serial primary key)');

    $this->artisan('lynx:backup:restore', ['backup' => $backup->id])
        ->expectsQuestion("Restoring replaces the database {$this->name}. Type its name to go on", $this->name)
        ->assertSuccessful();

    $site = DB::connection('backup_site');
    expect($site->table('notes')->count())->toBe(3)
        ->and($site->getSchemaBuilder()->hasTable('added_since'))->toBeFalse();
});

it('puts the database back when the import fails halfway', function (): void {
    $backup = app(DatabaseBackups::class)->create('Before the upgrade');
    [$entry, $dump] = [array_key_first($files = backupContents($backup->path)), array_first($files)];
    addToBackup($backup->path, $entry, file_get_contents($dump)."\nthis is not sql;\n");
    DB::connection('backup_site')->table('notes')->where('body', 'two')->delete();

    $this->artisan('lynx:backup:restore', ['backup' => $backup->id])
        ->expectsQuestion("Restoring replaces the database {$this->name}. Type its name to go on", $this->name)
        ->assertFailed();

    expect(DB::connection('backup_site')->table('notes')->count())->toBe(2)
        ->and(app()->isDownForMaintenance())->toBeFalse();
});
