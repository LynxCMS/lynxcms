<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LynxCms\Contracts\Actions\ActionHalted;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Media\Actions\BackfillMedia;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\MediaTables;

/**
 * lynx:media:backfill (ADR-0165): rows and usages for files stored before the library existed.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta');

    foreach ([$alpha, $beta] as $page) {
        $entry = lynx()->run(StoreMedia::class, ['page' => $page->id, 'field' => 'gallery', 'base64' => base64_encode(jpeg(40, 30)), 'filename' => 'still.jpg'])->value;
        lynx()->run(SavePage::class, ['id' => $page->id, 'values' => ['gallery' => [['values' => $entry]]]]);
    }

    // A site from before the library: the files and values, and no rows.
    DB::table(MediaTables::MEDIA)->delete();
});

it('adds the rows and usages of files pages already hold', function (): void {
    $this->artisan('lynx:media:backfill')->expectsOutputToContain('2')->assertSuccessful();

    expect(DB::table(MediaTables::MEDIA)->count())->toBe(2)
        ->and(DB::table(MediaTables::USAGES)->count())->toBe(2);
});

it('changes nothing the second time', function (): void {
    lynx()->run(BackfillMedia::class);
    $rows = DB::table(MediaTables::MEDIA)->orderBy('id')->get();

    $result = lynx()->run(BackfillMedia::class);

    expect($result->value)->toMatchArray(['rows' => 0])
        ->and(DB::table(MediaTables::MEDIA)->orderBy('id')->get())->toEqual($rows);
});

it('counts without writing on a dry run', function (): void {
    $result = lynx()->run(BackfillMedia::class, dryRun: true);

    expect($result->value)->toMatchArray(['rows' => 2])
        ->and(DB::table(MediaTables::MEDIA)->count())->toBe(0);
});

it('writes nothing when the action rolls back', function (): void {
    lynx()->hook(BackfillMedia::class)->after(fn (): never => throw new ActionHalted('No.'));

    expect(fn (): ActionResult => lynx()->run(BackfillMedia::class))->toThrow(ActionHalted::class)
        ->and(DB::table(MediaTables::MEDIA)->count())->toBe(0);
});

it('is not a tool for agents', function (): void {
    expect(BackfillMedia::exposedAsTool())->toBeFalse();
});
