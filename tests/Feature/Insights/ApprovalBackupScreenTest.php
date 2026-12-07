<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LynxCms\Contracts\Backups\DatabaseBackups;
use LynxCms\Insights\Actions\ApproveInsight;
use LynxCms\Insights\Actions\GenerateInsights;
use LynxCms\Insights\Admin\InsightsScreen;
use LynxCms\Insights\Insight;
use LynxCms\Insights\InsightSourceRegistry;
use LynxCms\Insights\InsightState;
use LynxCms\Insights\Models\InsightReport;
use LynxCms\Insights\Models\StoredInsight;
use LynxCms\Tests\Fixtures\Insights\FakeBackups;
use LynxCms\Tests\Fixtures\Insights\FixedSource;

/*
 * The backup before an approval on the Insights screen: approving asks whether to back up first,
 * naming the latest backup; the insight's card shows the backup like a step.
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
    $this->actingAs(new GenericUser(['id' => 1]));
});

function reviewedInsight(): Testable
{
    return Livewire::test(InsightsScreen::class)->call('review', test()->insight->id);
}

it('asks whether to back up before approving', function (): void {
    reviewedInsight()
        ->assertSeeHtml('data-backup-question="'.$this->insight->id.'"')
        ->assertDontSeeHtml('data-backup-latest');
});

it('names the latest backup in the question', function (): void {
    $this->backups->add('Nightly', new DateTimeImmutable('-2 hours'));

    reviewedInsight()->assertSeeHtml('data-backup-latest="1"')->assertDontSeeHtml('data-backup-reuse');
});

it('says a recent backup serves instead of a new one', function (): void {
    $this->backups->add('Nightly', new DateTimeImmutable('-3 minutes'));

    reviewedInsight()->assertSeeHtml('data-backup-reuse="1"');
});

it('backs up and approves', function (): void {
    reviewedInsight()->call('approve', $this->insight->id, true);

    expect($this->backups->made)->toHaveCount(1)
        ->and($this->insight->fresh()?->state)->toBe(InsightState::Approved);
});

it('approves without a backup', function (): void {
    reviewedInsight()->call('approve', $this->insight->id, false);

    expect($this->backups->made)->toBe([])
        ->and($this->insight->fresh()?->state)->toBe(InsightState::Approved);
});

it('does not ask when the setting always backs up', function (): void {
    config(['lynx-insights.backup' => 'always']);

    reviewedInsight()
        ->assertDontSeeHtml('data-backup-question')
        ->assertSeeHtml('data-backup-always');
});

it('says the site has no database backups', function (): void {
    $this->backups->isAvailable = false;

    reviewedInsight()
        ->assertDontSeeHtml('data-backup-question')
        ->assertSeeHtml('data-backup-none');
});

it('shows the backup an approved insight made', function (): void {
    lynx()->run(ApproveInsight::class, ['insight' => $this->insight->id]);

    Livewire::test(InsightsScreen::class)->set('state', 'approved')
        ->assertSeeHtml('data-insight-backup="1"');
});

it('lists a failed backup with the steps', function (): void {
    $this->backups->failure = 'Disk full';
    lynx()->run(ApproveInsight::class, ['insight' => $this->insight->id]);

    Livewire::test(InsightsScreen::class)
        ->assertSeeHtml('data-insight-step="backup" data-step-status="failed"')
        ->assertSeeHtml('data-step-details="backup"');
});

it('lists the backup while it is made', function (): void {
    StoredInsight::query()->whereKey($this->insight->id)->update(['state' => InsightState::Running, 'steps' => json_encode([['status' => 'pending']]), 'backup' => json_encode(['status' => 'pending'])]);

    Livewire::test(InsightsScreen::class)
        ->assertSeeHtml('data-insight-step="backup" data-step-status="pending"');
});
