<?php

declare(strict_types=1);

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use LynxCms\Backup\Models\StoredBackup;
use LynxCms\Core\Permissions\Role;
use LynxCms\Core\Support\Tables;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/*
 * Installing a module with Composer runs package:discover, but never the module's migrations.
 * Lynx then names the module that needs database changes, and lynx:migrate applies them once
 * the user says the database is backed up, or once the backup module made a backup.
 */

beforeEach(function (): void {
    app(Migrator::class)->path(dirname(__DIR__, 2).'/Fixtures/module/database/migrations');
});

/** What a listener writes after the named command finishes. */
function outputAfter(string $command): string
{
    $output = new BufferedOutput;
    event(new CommandFinished($command, new ArrayInput([]), $output, 0));

    return $output->fetch();
}

it('lists pending Lynx migrations by package and applies them once the backup is confirmed', function (): void {
    $this->artisan('lynx:migrate')
        ->expectsOutputToContain('lynxcms/fixture')
        ->expectsOutputToContain('2099_01_01_000000_create_lynx_fixture_notes')
        ->expectsConfirmation('Back up your database before these changes. Is it backed up?', 'yes')
        ->assertSuccessful();

    expect(Schema::hasTable('lynx_fixture_notes'))->toBeTrue();
});

it('changes nothing when the backup is not confirmed', function (): void {
    $this->artisan('lynx:migrate')
        ->expectsConfirmation('Back up your database before these changes. Is it backed up?', 'no')
        ->assertFailed();

    expect(Schema::hasTable('lynx_fixture_notes'))->toBeFalse();
});

it('skips the question with --force', function (): void {
    $this->artisan('lynx:migrate', ['--force' => true])->assertSuccessful();

    expect(Schema::hasTable('lynx_fixture_notes'))->toBeTrue();
});

it('says so when nothing is pending', function (): void {
    $this->artisan('lynx:migrate', ['--force' => true]);

    $this->artisan('lynx:migrate')->expectsOutputToContain('Nothing to migrate')->assertSuccessful();
});

it('warns after package:discover when a Lynx package has pending migrations', function (): void {
    expect(outputAfter('package:discover'))
        ->toContain('lynxcms/fixture')
        ->toContain('php artisan lynx:migrate');
});

it('stays quiet after other commands', function (): void {
    expect(outputAfter('route:list'))->toBe('');
});

it('stays quiet after package:discover when nothing is pending', function (): void {
    $this->artisan('lynx:migrate', ['--force' => true]);

    expect(outputAfter('package:discover'))->toBe('');
});

it('stays quiet after package:discover when the database cannot be reached', function (): void {
    $default = config('database.default');
    config(['database.connections.unreachable' => ['driver' => 'sqlite', 'database' => '/nonexistent/lynx.sqlite'], 'database.default' => 'unreachable']);

    try {
        expect(outputAfter('package:discover'))->toBe('');
    } finally {
        config(['database.default' => $default]);
    }
});

it('installs Lynx when it is not installed yet', function (): void {
    expect(DB::table(Tables::LANGUAGES)->count())->toBe(0);

    $this->artisan('lynx:migrate', ['--force' => true])->assertSuccessful();

    expect(DB::table(Tables::LANGUAGES)->where('code', 'default')->exists())->toBeTrue()
        ->and(lynx()->pages->get('/'))->not->toBeNull();
});

it('leaves an installed site as it is', function (): void {
    installLynx();
    Role::query()->where('name', 'editor')->delete();

    $this->artisan('lynx:migrate', ['--force' => true])->assertSuccessful();

    expect(Role::query()->where('name', 'editor')->exists())->toBeFalse();
});

it('backs up the database first when the owner chooses it', function (): void {
    backupSite();

    $this->artisan('lynx:migrate')
        ->expectsChoice('Back up the database before these changes?', 'backup', ['backup' => 'Back up, then apply them', 'skip' => 'Apply them without a backup', 'cancel' => 'Cancel'])
        ->assertSuccessful();

    expect(StoredBackup::query()->sole()->reason)->toBe('Before lynx:migrate')
        ->and(Schema::hasTable('lynx_fixture_notes'))->toBeTrue();
});

it('applies the changes without a backup when the owner chooses it', function (): void {
    backupSite();

    $this->artisan('lynx:migrate')
        ->expectsChoice('Back up the database before these changes?', 'skip', ['backup' => 'Back up, then apply them', 'skip' => 'Apply them without a backup', 'cancel' => 'Cancel'])
        ->assertSuccessful();

    expect(StoredBackup::query()->count())->toBe(0)
        ->and(Schema::hasTable('lynx_fixture_notes'))->toBeTrue();
});

it('changes nothing when the owner cancels', function (): void {
    backupSite();

    $this->artisan('lynx:migrate')
        ->expectsChoice('Back up the database before these changes?', 'cancel', ['backup' => 'Back up, then apply them', 'skip' => 'Apply them without a backup', 'cancel' => 'Cancel'])
        ->assertFailed();

    expect(Schema::hasTable('lynx_fixture_notes'))->toBeFalse();
});

it('backs up without asking with --backup', function (): void {
    backupSite();

    $this->artisan('lynx:migrate', ['--force' => true, '--backup' => true])->assertSuccessful();

    expect(StoredBackup::query()->count())->toBe(1)
        ->and(Schema::hasTable('lynx_fixture_notes'))->toBeTrue();
});

it('changes nothing when the backup fails', function (): void {
    unlink(backupSite());

    $this->artisan('lynx:migrate', ['--force' => true, '--backup' => true])->assertFailed();

    expect(Schema::hasTable('lynx_fixture_notes'))->toBeFalse();
});

it('makes no backup with --force alone', function (): void {
    backupSite();

    $this->artisan('lynx:migrate', ['--force' => true])->assertSuccessful();

    expect(StoredBackup::query()->count())->toBe(0);
});

it('refuses --backup without the backup module', function (): void {
    $this->artisan('lynx:migrate', ['--force' => true, '--backup' => true])->assertFailed();

    expect(Schema::hasTable('lynx_fixture_notes'))->toBeFalse();
});

it('backs up before the change that creates the backup module\'s own table', function (): void {
    backupSite();
    Schema::drop('lynx_backups');

    $this->artisan('lynx:migrate', ['--force' => true, '--backup' => true])->assertSuccessful();

    expect(Storage::disk('backups')->allFiles())->toHaveCount(1)
        ->and(Schema::hasTable('lynx_fixture_notes'))->toBeTrue();
});
