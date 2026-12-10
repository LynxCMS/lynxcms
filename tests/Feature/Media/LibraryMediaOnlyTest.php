<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LynxCms\Core\Actions\Pages\DeletePage;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Insights\InsightPeriod;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Admin\Livewire\MediaField;
use LynxCms\Media\Admin\Livewire\MediaLibrary;
use LynxCms\Media\Insights\UnusedMedia;
use LynxCms\Media\Library\LibraryFilter;
use LynxCms\Media\MediaTables;

/*
 * The media library holds images, video and audio (ADR-0166). Documents in a files field belong to
 * their page, as before the library: no row, so no library listing, Used in or Unused report.
 */

beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('downloads', 'files');
    lynx()->fields->add('clips', 'files', settings: ['extensions' => 'pdf mp4']);
    lynx()->templates->update('course', ['add' => ['downloads', 'clips']]);
    $this->alphaId = (int) createCourses('alpha')['alpha']->id;
    test()->actingAs(new GenericUser(['id' => 1]));
});

/** Stores a file for alpha's field and saves it there; returns its stored entry. */
function savedOnAlpha(string $field, string $name, string $bytes): array
{
    $entry = lynx()->run(StoreMedia::class, ['page' => test()->alphaId, 'field' => $field, 'base64' => base64_encode($bytes), 'filename' => $name])->value;
    lynx()->run(SavePage::class, ['id' => test()->alphaId, 'values' => [$field => [['values' => $entry]]]]);

    return $entry;
}

it('gives a page\'s document no library row', function (): void {
    $pdf = savedOnAlpha('downloads', 'brochure.pdf', '%PDF-1.4 test');

    expect(DB::table(MediaTables::MEDIA)->where('path', $pdf['file'])->exists())->toBeFalse()
        ->and(lynx()->pages->find('template=course, downloads.file*=brochure')->count())->toBe(1);
});

it('gives a video in a files field a library row', function (): void {
    $clip = savedOnAlpha('clips', 'tour.mp4', mp4Video());

    expect(DB::table(MediaTables::MEDIA)->where('path', $clip['file'])->value('mime'))->toStartWith('video/');
});

it('drops the row a page\'s document had', function (): void {
    $pdf = savedOnAlpha('downloads', 'brochure.pdf', '%PDF-1.4 test');
    DB::table(MediaTables::MEDIA)->insert(['disk' => 'public', 'path' => $pdf['file'], 'name' => 'brochure.pdf', 'mime' => 'application/pdf', 'bytes' => 10, 'home_page_id' => $this->alphaId, 'created_at' => now(), 'updated_at' => now()]);

    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['downloads' => [['values' => $pdf]]]]);

    expect(DB::table(MediaTables::MEDIA)->where('path', $pdf['file'])->exists())->toBeFalse();
});

it('refuses a document uploaded to the library', function (): void {
    lynx()->run(StoreMedia::class, ['base64' => base64_encode('%PDF-1.4 test'), 'filename' => 'notes.pdf']);
})->throws(ValidationException::class);

it('refuses a library upload whose content is no media, whatever its name', function (): void {
    lynx()->run(StoreMedia::class, ['base64' => base64_encode('<html><script>alert(1)</script></html>'), 'filename' => 'clip.mp4']);
})->throws(ValidationException::class);

it('lists no document row on the Media screen and counts none as unused', function (): void {
    DB::table(MediaTables::MEDIA)->insert(['disk' => 'public', 'path' => 'library/99/old.pdf', 'name' => 'old.pdf', 'mime' => 'application/pdf', 'bytes' => 10, 'created_at' => now()->subDays(60), 'updated_at' => now()->subDays(60)]);

    expect(Livewire::test(MediaLibrary::class)->html())->not->toContain('old.pdf')
        ->and(app(UnusedMedia::class)->insights(InsightPeriod::lastDays(30)))->toBe([])
        ->and(LibraryFilter::TYPES)->toBe(['images', 'video', 'audio']);
});

it('offers Choose from library only on a files field that takes video or audio', function (): void {
    expect(Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'downloads'])->html())->not->toContain('data-media-choose')
        ->and(Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'clips'])->html())->toContain('data-media-choose');
});

it('deletes a page\'s documents with it and keeps its video in the library', function (): void {
    $pdf = savedOnAlpha('downloads', 'brochure.pdf', '%PDF-1.4 test');
    $clip = savedOnAlpha('clips', 'tour.mp4', mp4Video());

    lynx()->run(DeletePage::class, ['page' => $this->alphaId]);

    expect(Storage::disk('public')->exists('lynx/'.$pdf['file']))->toBeFalse()
        ->and(Storage::disk('public')->exists('lynx/'.$clip['file']))->toBeTrue();
});
