<?php

declare(strict_types=1);

namespace LynxCms\Core\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Laravel\Prompts\Elements\Element;
use LynxCms\Contracts\Backups\CouldNotBackUp;
use LynxCms\Contracts\Backups\DatabaseBackups;
use LynxCms\Core\Console\Concerns\TerminalFeedback;
use LynxCms\Core\Languages\LanguageRegistry;
use LynxCms\Core\Migrations\PendingMigrations;
use LynxCms\Core\Support\Tables;
use Override;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;

/**
 * Runs the pending migrations of Lynx packages, after the user confirms the database is backed
 * up, then installs Lynx when it is not installed yet (no default language), so a new site has
 * its language, home page and roles. With a backup module (DatabaseBackups), it offers to back
 * up first. The app's own migrations are left to php artisan migrate.
 *
 * @internal
 */
final class MigrateCommand extends Command
{
    use TerminalFeedback;

    /** What the user may choose when a backup module is installed. */
    private const array CHOICES = ['backup' => 'Back up, then apply them', 'skip' => 'Apply them without a backup', 'cancel' => 'Cancel'];

    #[Override]
    protected $signature = 'lynx:migrate
        {--force : Apply without asking about a backup}
        {--backup : Back up the database first, without asking (needs a backup module)}';

    #[Override]
    protected $description = 'Apply the database changes of installed Lynx packages';

    public function handle(PendingMigrations $migrations): int
    {
        $pending = $migrations->byPackage();

        if ($pending === []) {
            $this->components->info('Nothing to migrate: every Lynx package is up to date.');

            return $this->installIfNeeded(self::SUCCESS);
        }

        $this->showPending($pending);

        if (! $this->isSafeToApply()) {
            return self::FAILURE;
        }

        $paths = array_values(array_intersect_key($migrations->paths(), $pending));

        return $this->installIfNeeded($this->call('migrate', ['--path' => $paths, '--realpath' => true, '--force' => true]));
    }

    /** The database is backed up, or the user chose to go on without a backup. */
    private function isSafeToApply(): bool
    {
        $backups = $this->availableBackups();

        if ($this->option('backup')) {
            return $backups instanceof DatabaseBackups ? $this->backUp($backups) : $this->refuse('--backup needs a backup module, such as lynxcms/backup, with a backup disk. Nothing changed.');
        }

        if ($this->option('force')) {
            return true;
        }

        if (! $backups instanceof DatabaseBackups) {
            if (confirm('Back up your database before these changes. Is it backed up?', default: false)) {
                return true;
            }

            return $this->refuse('Nothing changed. Back up the database, then run php artisan lynx:migrate again.');
        }

        return match (select('Back up the database before these changes?', self::CHOICES, default: 'backup')) {
            'backup' => $this->backUp($backups),
            'skip' => true,
            default => $this->refuse('Nothing changed.'),
        };
    }

    private function availableBackups(): ?DatabaseBackups
    {
        if (! $this->laravel->bound(DatabaseBackups::class)) {
            return null;
        }

        $backups = $this->laravel->make(DatabaseBackups::class);

        return $backups instanceof DatabaseBackups && $backups->isAvailable() ? $backups : null;
    }

    private function backUp(DatabaseBackups $backups): bool
    {
        try {
            $backup = $backups->create('Before lynx:migrate');
        } catch (CouldNotBackUp $exception) {
            return $this->refuse("The backup failed, so nothing changed: {$exception->getMessage()}");
        }

        $this->components->info("Backed up to {$backup->path}.");

        return true;
    }

    private function refuse(string $message): false
    {
        $this->components->warn($message);

        return false;
    }

    /** A site whose tables exist but that has no default language is installed now; installed sites are left as they are. */
    private function installIfNeeded(int $status): int
    {
        $languages = $this->laravel->make(LanguageRegistry::class);
        $languages->flush();

        if ($status !== self::SUCCESS || ! Schema::hasTable(Tables::LANGUAGES) || $languages->hasDefault()) {
            return $status;
        }

        return $this->call('lynx:install', ['--no-interaction' => true]);
    }

    /** @param  array<string, list<string>>  $pending */
    private function showPending(array $pending): void
    {
        $content = [];

        foreach ($pending as $package => $names) {
            $content[] = Element::heading($package);
            $content[] = Element::bulletedList($names);
        }

        $this->box('Pending database changes', $content, type: 'warning');
    }
}
