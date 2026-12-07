<?php

declare(strict_types=1);

namespace LynxCms\Tests\Fixtures\Insights;

use DateTimeImmutable;
use LynxCms\Contracts\Backups\BackupReference;
use LynxCms\Contracts\Backups\CouldNotBackUp;
use LynxCms\Contracts\Backups\DatabaseBackups;
use LynxCms\Core\Actions\Runner\ActionRunner;

/** Database backups kept in memory: each create() adds one, or throws when told to fail. */
final class FakeBackups implements DatabaseBackups
{
    /** @var list<BackupReference> newest last */
    public array $made = [];

    /** @var list<string> who was acting when each backup was made */
    public array $actors = [];

    public function __construct(public bool $isAvailable = true, public ?string $failure = null) {}

    public function isAvailable(): bool
    {
        return $this->isAvailable;
    }

    public function create(string $reason): BackupReference
    {
        if ($this->failure !== null) {
            throw new CouldNotBackUp($this->failure);
        }

        $this->actors[] = app(ActionRunner::class)->actor()->kind;

        return $this->add($reason, new DateTimeImmutable);
    }

    /** A finished backup made at the given time, as if made earlier. */
    public function add(string $reason, DateTimeImmutable $createdAt): BackupReference
    {
        $backup = new BackupReference(count($this->made) + 1, ['backups'], "lynx/backup-{$createdAt->format('U')}.zip", 2048, $createdAt, $reason, 'system');
        $this->made[] = $backup;

        return $backup;
    }

    public function latest(): ?BackupReference
    {
        return $this->made === [] ? null : array_last($this->made);
    }

    public function all(): array
    {
        return array_reverse($this->made);
    }
}
