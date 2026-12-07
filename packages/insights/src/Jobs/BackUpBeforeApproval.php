<?php

declare(strict_types=1);

namespace LynxCms\Insights\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LynxCms\Contracts\Actions\Actor;
use LynxCms\Contracts\Backups\BackupReference;
use LynxCms\Contracts\Backups\CouldNotBackUp;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Insights\Actions\RecordApprovalBackup;
use LynxCms\Insights\Backups\ApprovalBackup;
use LynxCms\Insights\Backups\ApprovalBackups;
use LynxCms\Insights\InsightState;
use LynxCms\Insights\Models\StoredInsight;
use LynxCms\Insights\PlanSteps;
use Throwable;

/**
 * Backs up the database before an approved plan runs, then queues the plan's steps as the editor
 * who approved. Its own job, not a chain: the insight records the backup like a step, and a failed
 * backup reopens the insight without running a step. The backup is made as the system, since it
 * only adds a file and a reviewer without the backup module's permission is protected too. It is
 * tried once: a backup that failed is reported, and approving again makes another.
 *
 * @internal
 */
final class BackUpBeforeApproval implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $insight, public readonly Actor $actor) {}

    public function handle(): void
    {
        try {
            $backup = lynx()->actingAs(Actor::system(), fn (): BackupReference => $this->backUp());
        } catch (Throwable $e) {
            // The backup module reports its own failures; anything else is reported here.
            if (! $e instanceof CouldNotBackUp) {
                report($e);
            }

            $this->record(['failure' => Str::limit($e->getMessage(), 2000), 'exception' => $e::class, 'trace' => Str::limit($e->getTraceAsString(), PlanSteps::TRACE_LIMIT)]);

            return;
        }

        $insight = $this->record(['backup' => ApprovalBackup::done($backup)]);

        // Stopped while the backup was made: the backup is kept, and no step runs.
        if ($insight?->state === InsightState::Running) {
            ApplyStep::queueFor($insight, $this->actor);
        }
    }

    /** The job gave up (the worker's timeout, a lost connection): the backup is marked failed. */
    public function failed(Throwable $exception): void
    {
        $this->record(['failure' => Str::limit($exception->getMessage(), 2000), 'exception' => $exception::class, 'trace' => Str::limit($exception->getTraceAsString(), PlanSteps::TRACE_LIMIT)]);
    }

    private function backUp(): BackupReference
    {
        $backups = app(ApprovalBackups::class)->backups() ?? throw new CouldNotBackUp('No module can back up this database.');

        return $backups->create("Before approving insight #{$this->insight}");
    }

    /** @param  array<string, mixed>  $outcome */
    private function record(array $outcome): ?StoredInsight
    {
        try {
            return lynx()->actingAs(Actor::system(), fn (): ActionResult => lynx()->run(RecordApprovalBackup::class, ['insight' => $this->insight, ...$outcome]))->valueAs(StoredInsight::class);
        } catch (ValidationException) {
            // The insight was deleted, or approved again meanwhile.
            return null;
        }
    }
}
