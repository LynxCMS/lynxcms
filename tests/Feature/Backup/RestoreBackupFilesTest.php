<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use LynxCms\Contracts\Backups\DatabaseBackups;

/*
 * lynx:backup:restore --files: the files of a backup that has them go back where they were. Files
 * added since stay, and nothing is written outside the folders the module backs up.
 */

beforeEach(function (): void {
    installLynx();
    backupSite();
    $this->files = testingPath('backup').'/files';
    File::ensureDirectoryExists($this->files.'/uploads');
    file_put_contents($this->files.'/uploads/logo.svg', 'old logo');
    config([
        'lynx-backup.include_files' => true,
        'lynx-backup.files' => [$this->files],
        'app.maintenance.driver' => 'cache',
        'app.maintenance.store' => 'maintenance',
        'cache.stores.maintenance' => ['driver' => 'array'],
    ]);
    $this->backup = app(DatabaseBackups::class)->create('Before the upgrade');
    file_put_contents($this->files.'/uploads/logo.svg', 'new logo');
    file_put_contents($this->files.'/uploads/added.txt', 'added since');
});

it('puts back the files of the backup', function (): void {
    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id, '--files' => true])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertSuccessful();

    expect(file_get_contents($this->files.'/uploads/logo.svg'))->toBe('old logo')
        ->and(file_get_contents($this->files.'/uploads/added.txt'))->toBe('added since');
});

it('leaves the files alone without --files', function (): void {
    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertSuccessful();

    expect(file_get_contents($this->files.'/uploads/logo.svg'))->toBe('new logo');
});

it('refuses files outside the folders the module backs up', function (): void {
    addToBackup((string) $this->backup->path, ltrim(testingPath('backup').'/elsewhere.txt', '/'), 'outside');

    $this->artisan('lynx:backup:restore', ['backup' => $this->backup->id, '--files' => true])
        ->expectsQuestion('Restoring replaces the database site.sqlite. Type its name to go on', 'site.sqlite')
        ->assertFailed();

    expect(file_exists(testingPath('backup').'/elsewhere.txt'))->toBeFalse()
        ->and(file_get_contents($this->files.'/uploads/logo.svg'))->toBe('new logo');
});
