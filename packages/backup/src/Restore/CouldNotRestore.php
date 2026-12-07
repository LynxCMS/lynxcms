<?php

declare(strict_types=1);

namespace LynxCms\Backup\Restore;

use RuntimeException;
use Throwable;

/**
 * A backup could not be restored. When the database was already changed, the site stays in
 * maintenance mode and the safety backup puts it back.
 *
 * @internal
 */
final class CouldNotRestore extends RuntimeException
{
    public function __construct(string $message, public readonly bool $databaseChanged = false, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
