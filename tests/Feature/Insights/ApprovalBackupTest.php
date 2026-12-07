<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Validation\ValidationException;
use LynxCms\Contracts\Actions\Actor;
use LynxCms\Contracts\Backups\CouldNotBackUp;
use LynxCms\Contracts\Backups\DatabaseBackups;
use LynxCms\Core\Actions\Runner\ActionRunner;
use LynxCms\Insights\Actions\ApproveInsight;
use LynxCms\Insights\Actions\GenerateInsights;
use LynxCms\Insights\Actions\StopInsight;
use LynxCms\Insights\Insight;
use LynxCms\Insights\InsightSourceRegistry;
use LynxCms\Insights\InsightState;
use LynxCms\Insights\Jobs\BackUpBeforeApproval;
use LynxCms\Insights\Models\InsightReport;
use LynxCms\Insights\Models\StoredInsight;
use LynxCms\Tests\Fixtures\Insights\FakeBackups;
use LynxCms\Tests\Fixtures\Insights\FixedSource;

/*
 * A database backup before an approval: with a DatabaseBackups binding, approving backs up the
 * database first, as the system, then queues the plan's steps. The insight keeps the backup's
 * reference, and a failed backup reopens it without running a step.
 */

beforeEach(function (): void {
    courseSite();
    ['alpha' => $this->alpha] = createCourses('alpha');
    $this->backups = new FakeBackups;
    app()->instance(DatabaseBackups::class, $this->backups);
    $source = new FixedSource('fixed', [new Insight('Price alpha', 'Because.', pages: [$this->alpha->id], plan: [
        ['action' => 'pages.save', 'arguments' => ['id' => $this->alpha->id, 'values' => ['price' => 40]]],
    ])]);
    app()->instance(InsightSourceRegistry::class, new InsightSourceRegistry(app()));
    app(InsightSourceRegistry::class)->add($source);
    $this->insight = lynx()->run(GenerateInsights::class)->valueAs(InsightReport::class)->insights()->firstOrFail();
});

function approveWithBackup(StoredInsight $insight, array $input = []): ?StoredInsight
{
    lynx()->run(ApproveInsight::class, ['insight' => $insight->id, ...$input]);

    return $insight->fresh();
}

function priceOfAlpha(): mixed
{
    return lynx()->pages->get(test()->alpha->id)?->price;
}

it('backs up the database as the system before the steps run', function (): void {
    $insight = approveWithBackup($this->insight);

    expect($this->backups->made)->toHaveCount(1)
        ->and($this->backups->actors)->toBe([Actor::SYSTEM])
        ->and($insight?->state)->toBe(InsightState::Approved)
        ->and($insight?->backup['status'] ?? null)->toBe('done')
        ->and($insight?->backup['id'] ?? null)->toBe(1)
        ->and(priceOfAlpha())->toBe(40);
});

it('queues the backup and marks it running before any step', function (): void {
    Bus::fake();

    $insight = approveWithBackup($this->insight);

    Bus::assertDispatched(BackUpBeforeApproval::class, fn (BackUpBeforeApproval $job): bool => $job->insight === $this->insight->id);
    Bus::assertNothingBatched();
    expect($insight?->state)->toBe(InsightState::Running)
        ->and($insight?->backup)->toBe(['status' => 'pending']);
});

it('approves without a backup when asked to', function (): void {
    $insight = approveWithBackup($this->insight, ['backup' => false]);

    expect($this->backups->made)->toBe([])
        ->and($insight?->backup)->toBeNull()
        ->and($insight?->state)->toBe(InsightState::Approved);
});

it('backs up only when asked to with the setting never', function (): void {
    config(['lynx-insights.backup' => 'never']);

    approveWithBackup($this->insight);

    expect($this->backups->made)->toBe([]);
});

it('approves without a backup when no backups can be made', function (): void {
    $this->backups->isAvailable = false;

    $insight = approveWithBackup($this->insight);

    expect($this->backups->made)->toBe([])
        ->and($insight?->state)->toBe(InsightState::Approved);
});

it('refuses a backup the site cannot make', function (): void {
    $this->backups->isAvailable = false;

    expect(fn (): ?StoredInsight => approveWithBackup($this->insight, ['backup' => true]))->toThrow(ValidationException::class);
    expect($this->insight->fresh()?->state)->toBe(InsightState::Open);
});

it('reuses a backup made in the last minutes', function (): void {
    $this->backups->add('Nightly', new DateTimeImmutable('-5 minutes'));

    $insight = approveWithBackup($this->insight);

    expect($this->backups->made)->toHaveCount(1)
        ->and($insight?->backup['id'] ?? null)->toBe(1)
        ->and($insight?->backup['reused'] ?? null)->toBeTrue()
        ->and(priceOfAlpha())->toBe(40);
});

it('makes a new backup when the latest is older than the reuse window', function (): void {
    $this->backups->add('Nightly', new DateTimeImmutable('-11 minutes'));

    $insight = approveWithBackup($this->insight);

    expect($this->backups->made)->toHaveCount(2)
        ->and($insight?->backup['id'] ?? null)->toBe(2)
        ->and($insight?->backup['reused'] ?? false)->toBeFalse();
});

it('reopens the insight without running a step when the backup fails', function (): void {
    Exceptions::fake();
    $this->backups->failure = 'Disk full';

    $insight = approveWithBackup($this->insight);

    expect($insight?->state)->toBe(InsightState::Open)
        ->and($insight?->backup['status'] ?? null)->toBe('failed')
        ->and($insight?->backup['error'] ?? null)->toBe('Disk full')
        ->and($insight?->backup['exception'] ?? null)->toBe(CouldNotBackUp::class)
        ->and(array_column($insight?->steps ?? [], 'status'))->toBe(['stopped'])
        ->and(priceOfAlpha())->toBeNull();
});

it('runs the steps when approved again after a failed backup', function (): void {
    $this->backups->failure = 'Disk full';
    approveWithBackup($this->insight);
    $this->backups->failure = null;

    $insight = approveWithBackup($this->insight);

    expect($insight?->state)->toBe(InsightState::Approved)
        ->and($insight?->backup['status'] ?? null)->toBe('done')
        ->and(priceOfAlpha())->toBe(40);
});

it('marks the backup failed when its job gives up', function (): void {
    Bus::fake();
    approveWithBackup($this->insight);

    new BackUpBeforeApproval($this->insight->id, Actor::system())->failed(new RuntimeException('Timed out'));

    $insight = $this->insight->fresh();
    expect($insight?->state)->toBe(InsightState::Open)
        ->and($insight?->backup['status'] ?? null)->toBe('failed')
        ->and($insight?->backup['error'] ?? null)->toBe('Timed out');
});

it('keeps the backup but runs no step when the approval was stopped meanwhile', function (): void {
    Bus::fake();
    $approver = app(ActionRunner::class)->actor();
    approveWithBackup($this->insight);
    lynx()->run(StopInsight::class, ['insight' => $this->insight->id]);
    Bus::fake();

    new BackUpBeforeApproval($this->insight->id, $approver)->handle();

    $insight = $this->insight->fresh();
    Bus::assertNothingBatched();
    expect($insight?->state)->toBe(InsightState::Open)
        ->and($insight?->backup['status'] ?? null)->toBe('done')
        ->and(priceOfAlpha())->toBeNull();
});

it('makes no backup in a dry run', function (): void {
    lynx()->run(ApproveInsight::class, ['insight' => $this->insight->id], dryRun: true);

    expect($this->backups->made)->toBe([]);
});
