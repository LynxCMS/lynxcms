<?php

declare(strict_types=1);

namespace LynxCms\Insights\Actions;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use LynxCms\Core\Actions\Action;
use LynxCms\Core\Actions\Runner\ActionContext;
use LynxCms\Core\Actions\Runner\Input;
use LynxCms\Core\Support\Value;
use LynxCms\Insights\Backups\ApprovalBackup;
use LynxCms\Insights\InsightState;
use LynxCms\Insights\Models\StoredInsight;
use LynxCms\Insights\PageBasis;
use LynxCms\Insights\PlanSteps;

/**
 * Keeps the outcome of the database backup made before an approval. With the backup's reference,
 * the insight keeps it, and its job then queues the steps when the insight still runs. With a
 * failure, the insight is open again and its waiting steps are marked stopped, so none runs. Not a
 * tool: BackUpBeforeApproval runs it, as the system.
 *
 * @internal
 */
final class RecordApprovalBackup extends Action
{
    public function __construct(private readonly PageBasis $basis) {}

    public static function name(): string
    {
        return 'insights.record_backup';
    }

    public static function description(): string
    {
        return 'Keep the outcome of the database backup made before an insight\'s approval.';
    }

    public static function permission(): string
    {
        return 'insights.review';
    }

    public static function exposedAsTool(): bool
    {
        return false;
    }

    public static function rules(): array
    {
        return [
            'insight' => ['required', 'integer'],
            'backup' => ['required_without:failure', 'array'],
            'backup.id' => ['required_with:backup', 'integer'],
            'backup.disks' => ['required_with:backup', 'array'],
            'backup.disks.*' => ['string'],
            'backup.path' => ['required_with:backup', 'string'],
            'backup.size' => ['required_with:backup', 'integer', 'min:0'],
            'backup.created_at' => ['required_with:backup', 'date'],
            'failure' => ['required_without:backup', 'string', 'max:2000'],
            'exception' => ['sometimes', 'nullable', 'string', 'max:255'],
            'trace' => ['sometimes', 'nullable', 'string', 'max:'.(PlanSteps::TRACE_LIMIT + 3)],
        ];
    }

    public static function schema(JsonSchema $schema): array
    {
        return [
            'insight' => $schema->integer()->description('The id of the insight.')->required(),
            'backup' => $schema->object()->description('The backup made: id, disks, path, size and created_at.'),
            'failure' => $schema->string()->description('The error that stopped the backup.'),
            'exception' => $schema->string()->description('With failure: the class of the exception.'),
            'trace' => $schema->string()->description('With failure: its stack trace.'),
        ];
    }

    public function handle(Input $input, ActionContext $context): StoredInsight
    {
        // Locked: an editor may stop the approval at the same time.
        $insight = StoredInsight::query()->lockForUpdate()->find($input->int('insight'));

        if (! $insight instanceof StoredInsight || ! ApprovalBackup::isPending($insight->backup)) {
            throw ValidationException::withMessages(['insight' => Value::string(__('lynx-insights::validation.backup_kept'))]);
        }

        $failure = $input->string('failure');

        if ($failure !== null) {
            return $this->fail($insight, ApprovalBackup::failure($failure, $input->string('exception') ?? '', $input->string('trace') ?? ''), $context);
        }

        $insight->update(['backup' => $this->done(Value::array($input->get('backup')))]);
        $context->changes->updated('insight', $insight->id, "Back up the database before approving insight {$insight->title}");

        return $insight;
    }

    /**
     * @param  array<mixed>  $backup
     * @return array{status: string, id: int, disks: list<string>, path: string, size: int, created_at: string, reused: bool}
     */
    private function done(array $backup): array
    {
        return [
            'status' => PlanSteps::DONE,
            'id' => Value::int($backup['id'] ?? null),
            'disks' => Value::strings($backup['disks'] ?? []),
            'path' => Value::string($backup['path'] ?? null),
            'size' => Value::int($backup['size'] ?? null),
            'created_at' => Value::string($backup['created_at'] ?? null),
            'reused' => false,
        ];
    }

    /** @param  array{status: string, error?: string, exception?: string, trace?: string, failed_at?: string}  $failure */
    private function fail(StoredInsight $insight, array $failure, ActionContext $context): StoredInsight
    {
        $values = ['backup' => $failure];

        if ($insight->state === InsightState::Running) {
            $steps = array_map(fn (array $step): array => $step['status'] === PlanSteps::PENDING ? ['status' => PlanSteps::STOPPED] : $step, $insight->steps ?? []);
            $values += ['state' => InsightState::Open, 'steps' => $steps, 'basis' => $this->basis->of($insight->pages)];
        }

        $insight->update($values);
        $context->changes->updated('insight', $insight->id, "Database backup before approving insight {$insight->title} failed: no change made");

        return $insight;
    }
}
