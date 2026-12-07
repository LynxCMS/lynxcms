<?php

declare(strict_types=1);

namespace LynxCms\Insights\Backups;

use DateTimeImmutable;
use Illuminate\Contracts\Container\Container;
use LynxCms\Contracts\Backups\BackupReference;
use LynxCms\Contracts\Backups\DatabaseBackups;
use LynxCms\Core\Support\Value;

/**
 * Whether an approval backs up the database first: only with a module bound to DatabaseBackups that
 * can make one, and as the `lynx-insights.backup` setting says. "ask" asks in the admin and backs up
 * everywhere else, "always" backs up without asking, and "never" backs up only when asked to.
 *
 * @internal
 */
final readonly class ApprovalBackups
{
    public const string ASK = 'ask';

    public const string ALWAYS = 'always';

    public const string NEVER = 'never';

    public function __construct(private Container $container) {}

    /** The module's backups, or null when nothing is bound or it cannot make a backup here. */
    public function backups(): ?DatabaseBackups
    {
        if (! $this->container->bound(DatabaseBackups::class)) {
            return null;
        }

        $backups = $this->container->make(DatabaseBackups::class);

        return $backups instanceof DatabaseBackups && $backups->isAvailable() ? $backups : null;
    }

    public function isAvailable(): bool
    {
        return $this->backups() instanceof DatabaseBackups;
    }

    /** Whether an approval that does not say backs up first. */
    public function isDefault(): bool
    {
        return $this->mode() !== self::NEVER && $this->isAvailable();
    }

    /** Whether the admin asks before an approval. */
    public function asks(): bool
    {
        return $this->mode() === self::ASK && $this->isAvailable();
    }

    public function latest(): ?BackupReference
    {
        return $this->backups()?->latest();
    }

    /** The latest backup when it is newer than `lynx-insights.backup_reuse_minutes`: an approval uses it. */
    public function recent(): ?BackupReference
    {
        $latest = $this->latest();
        $since = new DateTimeImmutable('-'.Value::int(config('lynx-insights.backup_reuse_minutes'), 10).' minutes');

        return $latest instanceof BackupReference && $latest->createdAt >= $since ? $latest : null;
    }

    private function mode(): string
    {
        $mode = Value::string(config('lynx-insights.backup'), self::ASK);

        return in_array($mode, [self::ALWAYS, self::NEVER], true) ? $mode : self::ASK;
    }
}
