<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LynxCms\Core\Actions\Pages\DeletePage;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Pages\TrashPage;
use LynxCms\Insights\Insight;
use LynxCms\Insights\InsightPeriod;
use LynxCms\Insights\InsightSource;
use LynxCms\Insights\InsightSourceRegistry;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Insights\UnusedMedia;
use LynxCms\Media\MediaTables;

/*
 * The Unused media insight (ADR-0163): files no live, draft or trashed page has used for 30 days,
 * with their count and size. It only informs, and points to the library's Unused filter.
 */

beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images');
    lynx()->templates->update('course', ['add' => ['gallery']]);
    $this->alphaId = (int) createCourses('alpha')['alpha']->id;
});

/** Stores a library file; returns its stored entry without its id. */
function unusedUpload(string $name): array
{
    $entry = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(40, 30)), 'filename' => $name])->value;
    unset($entry['id']);

    return $entry;
}

/** @return list<Insight> */
function unusedInsights(): array
{
    return app(UnusedMedia::class)->insights(InsightPeriod::lastDays(30));
}

it('is a source of the insights report', function (): void {
    expect(array_map(fn (InsightSource $source): string => $source->key(), app(InsightSourceRegistry::class)->all()))->toContain('unused-media');
});

it('reports files no page has used for 30 days, with their count and size', function (): void {
    $this->travel(-40)->days();
    $first = unusedUpload('a.jpg');
    unusedUpload('b.jpg');
    $this->travelBack();

    $insights = unusedInsights();

    expect($insights)->toHaveCount(1)
        ->and($insights[0]->plan)->toBe([])
        ->and($insights[0]->pages)->toBe([])
        ->and($insights[0]->evidence[0]['value'])->toBe(2)
        ->and($insights[0]->title->replace['count'])->toBe(2)
        ->and($first['bytes'])->toBeGreaterThan(0);
});

it('leaves out files used now and files uploaded less than 30 days ago', function (): void {
    $this->travel(-40)->days();
    $used = unusedUpload('used.jpg');
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $used]]]]);
    $this->travelBack();
    unusedUpload('new.jpg');

    expect(unusedInsights())->toBe([]);
});

it('counts the 30 days from when a page stopped using the file', function (): void {
    $this->travel(-60)->days();
    $file = unusedUpload('old.jpg');
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $file]]]]);
    $this->travel(50)->days();
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => []]]);
    $this->travelBack();

    expect(DB::table(MediaTables::MEDIA)->where('path', $file['file'])->value('unused_since'))->not->toBeNull()
        ->and(unusedInsights())->toBe([]);

    $this->travel(25)->days();
    expect(unusedInsights())->toHaveCount(1);
});

it('forgets when a file was unused once a page uses it again', function (): void {
    $this->travel(-40)->days();
    $file = unusedUpload('again.jpg');
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $file]]]]);
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => []]]);
    $this->travelBack();

    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $file]]]]);

    expect(DB::table(MediaTables::MEDIA)->where('path', $file['file'])->value('unused_since'))->toBeNull()
        ->and(unusedInsights())->toBe([]);
});

it('counts the 30 days from when the last page using a file was deleted', function (): void {
    $this->travel(-60)->days();
    $file = unusedUpload('kept.jpg');
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $file]]]]);
    lynx()->run(TrashPage::class, ['page' => $this->alphaId]);
    $this->travelBack();

    expect(unusedInsights())->toBe([]);

    lynx()->run(DeletePage::class, ['page' => $this->alphaId]);

    expect(DB::table(MediaTables::MEDIA)->where('path', $file['file'])->value('unused_since'))->not->toBeNull()
        ->and(unusedInsights())->toBe([]);
});
