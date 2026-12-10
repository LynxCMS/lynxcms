<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LynxCms\Core\Actions\Pages\DeletePage;
use LynxCms\Core\Actions\Pages\DiscardDraft;
use LynxCms\Core\Actions\Pages\PurgeOrphanedValues;
use LynxCms\Core\Actions\Pages\SaveDraft;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Pages\TrashPage;
use LynxCms\Media\Actions\PruneMedia;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\MediaTables;

/**
 * The library's rows and usages (ADR-0161, ADR-0165): a page's upload gets its row when a save
 * keeps it, usages follow the page's values, and files with a row outlive their page.
 */
beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->fields->add('handouts', 'files', settings: ['private' => true]);
    lynx()->templates->update('course', ['add' => ['gallery', 'handouts']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta');
    $this->alphaId = (int) $alpha->id;
    $this->betaId = (int) $beta->id;
});

/** @return array<string, mixed> */
function libraryUpload(int $pageId, string $field = 'gallery', string $name = 'harbor.jpg'): array
{
    $content = $field === 'gallery' ? jpeg(400, 300) : '%PDF-1.4 handout';

    return lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => $field, 'base64' => base64_encode($content), 'filename' => $field === 'gallery' ? $name : 'handout.pdf'])->value;
}

/** @param  list<array<string, mixed>>  $entries */
function keepInGallery(int $pageId, array $entries): void
{
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => ['gallery' => array_map(fn (array $entry): array => ['values' => $entry], $entries)]]);
}

function mediaRow(string $file): ?object
{
    return DB::table(MediaTables::MEDIA)->where('path', $file)->first();
}

/** @return list<int> */
function usagePages(string $file): array
{
    return DB::table(MediaTables::USAGES)->join(MediaTables::MEDIA, MediaTables::MEDIA.'.id', '=', MediaTables::USAGES.'.media_id')
        ->where('path', $file)->orderBy('page_id')->pluck('page_id')->map(fn (mixed $id): int => (int) $id)->all();
}

it('adds a row and a usage when a save keeps an upload', function (): void {
    $entry = libraryUpload($this->alphaId);
    expect(mediaRow($entry['file']))->toBeNull();

    keepInGallery($this->alphaId, [$entry]);

    expect(mediaRow($entry['file']))->toMatchObject(['home_page_id' => $this->alphaId, 'mime' => 'image/jpeg', 'width' => 400, 'height' => 300, 'bytes' => $entry['bytes'], 'name' => basename($entry['file'])])
        ->and(usagePages($entry['file']))->toBe([$this->alphaId]);
});

it('keeps the row when the file leaves the page, without a usage', function (): void {
    $entry = libraryUpload($this->alphaId);
    keepInGallery($this->alphaId, [$entry]);
    keepInGallery($this->alphaId, []);

    expect(mediaRow($entry['file']))->not->toBeNull()
        ->and(usagePages($entry['file']))->toBe([]);

    lynx()->run(PruneMedia::class, ['older_than_hours' => 0]);
    expect(Storage::disk('public')->exists('lynx/'.$entry['file']))->toBeTrue();
});

it('lets prune delete an upload no save kept', function (): void {
    $entry = libraryUpload($this->alphaId);
    lynx()->run(PruneMedia::class, ['older_than_hours' => 0]);

    expect(Storage::disk('public')->exists('lynx/'.$entry['file']))->toBeFalse();
});

it('gives no row to a private field\'s files', function (): void {
    $entry = libraryUpload($this->alphaId, 'handouts');
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['handouts' => [['values' => $entry]]]]);

    expect(DB::table(MediaTables::MEDIA)->count())->toBe(0);
});

it('records a file inside a matrix block under the matrix field and the file\'s item', function (): void {
    lynx()->fields->add('blocks', 'matrix', settings: ['types' => [['slug' => 'still', 'fields' => [['name' => 'gallery']]]]]);
    lynx()->templates->update('course', ['add' => ['blocks']]);
    $entry = libraryUpload($this->alphaId);
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['blocks' => [['type' => 'still', 'values' => ['gallery' => [['key' => '01JZZZZZZZZZZZZZZZZZZZZZZZ', 'values' => $entry]]]]]]]);

    expect(DB::table(MediaTables::USAGES)->first())->toMatchObject([
        'page_id' => $this->alphaId,
        'field_id' => lynx()->fields->find('blocks')?->id,
        'item_key' => '01JZZZZZZZZZZZZZZZZZZZZZZZ',
        'language_id' => null,
    ]);
});

it('records the language of a file for one language', function (): void {
    lynx()->fields->update('gallery', ['settings' => ['max_files' => 3, 'per_language' => true]]);
    $entry = libraryUpload($this->alphaId);
    keepInGallery($this->alphaId, [$entry + ['language' => 'pt']]);

    expect(DB::table(MediaTables::USAGES)->value('language_id'))->toBe(lynx()->languages->get('pt')->id);
});

it('keeps a deleted page\'s files and makes them library files', function (): void {
    $entry = libraryUpload($this->alphaId);
    keepInGallery($this->alphaId, [$entry]);
    lynx()->run(TrashPage::class, ['page' => $this->alphaId]);
    expect(usagePages($entry['file']))->toBe([$this->alphaId]);

    lynx()->run(DeletePage::class, ['page' => $this->alphaId]);

    expect(mediaRow($entry['file']))->toMatchObject(['home_page_id' => null])
        ->and(usagePages($entry['file']))->toBe([])
        ->and(Storage::disk('public')->exists('lynx/'.$entry['file']))->toBeTrue();
});

it('counts orphaned values as uses until they are purged', function (): void {
    $entry = libraryUpload($this->alphaId);
    keepInGallery($this->alphaId, [$entry]);
    lynx()->templates->update('course', ['remove' => ['gallery']]);
    expect(usagePages($entry['file']))->toBe([$this->alphaId]);

    lynx()->run(PurgeOrphanedValues::class, ['page' => $this->alphaId]);

    expect(usagePages($entry['file']))->toBe([]);
});

it('lists a draft\'s use and drops it with the draft', function (): void {
    $entry = libraryUpload($this->alphaId);
    lynx()->run(SaveDraft::class, ['page' => $this->alphaId, 'values' => ['gallery' => [['values' => $entry]]]]);
    $draftId = (int) DB::table('lynx_pages')->where('draft_of', $this->alphaId)->value('id');
    expect(usagePages($entry['file']))->toBe([$draftId]);

    lynx()->run(DiscardDraft::class, ['page' => $this->alphaId]);

    expect(usagePages($entry['file']))->toBe([])
        ->and(mediaRow($entry['file']))->not->toBeNull();
});

it('drops rows of a field made private and adds them back when it is public again', function (): void {
    $entry = libraryUpload($this->alphaId);
    keepInGallery($this->alphaId, [$entry]);

    lynx()->fields->update('gallery', ['settings' => ['max_files' => 3, 'private' => true]]);
    expect(mediaRow($entry['file']))->toBeNull();

    lynx()->fields->update('gallery', ['settings' => ['max_files' => 3, 'private' => false]]);
    expect(usagePages($entry['file']))->toBe([$this->alphaId]);
});

it('writes nothing when the save is a dry run', function (): void {
    $entry = libraryUpload($this->alphaId);
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $entry]]]], dryRun: true);

    expect(DB::table(MediaTables::MEDIA)->count())->toBe(0)
        ->and(DB::table(MediaTables::USAGES)->count())->toBe(0);
});
