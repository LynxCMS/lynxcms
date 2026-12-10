<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LynxCms\Core\Actions\Fields\UpdateField;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\MediaPaths;
use LynxCms\Media\MediaTables;

/*
 * A field's files move to the private disk when it becomes private (ADR-0077), but library files
 * are shared and stay public (ADR-0162). While a field holds one, fields.update refuses to make it
 * private, so no page names a file that isn't on its disk and no used file looks unused.
 */

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta');
    $this->alphaId = (int) $alpha->id;
    $this->betaId = (int) $beta->id;
    $library = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(40, 30)), 'filename' => 'harbor.jpg'])->value;
    unset($library['id']);
    $this->library = $library;
});

function keepGallery(int $pageId, array $entries): void
{
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => ['gallery' => array_map(fn (array $values): array => ['values' => $values], $entries)]]);
}

function pageGalleryUpload(int $pageId): array
{
    return lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(20, 20)), 'filename' => 'still.jpg'])->value;
}

it('refuses to make a field private while it holds a library file', function (): void {
    keepGallery($this->alphaId, [$this->library]);

    expect(fn () => lynx()->fields->update('gallery', ['settings' => ['max_files' => 3, 'private' => true]]))
        ->toThrow(ValidationException::class);

    expect(lynx()->fields->get('gallery')->config()['private'] ?? false)->toBeFalse()
        ->and(Storage::disk('public')->exists(app(MediaPaths::class)->path($this->library['file'])))->toBeTrue()
        ->and(DB::table(MediaTables::USAGES)->count())->toBe(1);
});

it('refuses on a dry run too', function (): void {
    keepGallery($this->alphaId, [$this->library]);

    expect(fn (): ActionResult => lynx()->run(UpdateField::class, ['field' => 'gallery', 'settings' => ['max_files' => 3, 'private' => true]], dryRun: true))
        ->toThrow(ValidationException::class);
});

it('makes a field private once its library files are removed', function (): void {
    keepGallery($this->alphaId, [$this->library]);
    keepGallery($this->alphaId, []);

    lynx()->fields->update('gallery', ['settings' => ['max_files' => 3, 'private' => true]]);

    expect(lynx()->fields->get('gallery')->config()['private'] ?? false)->toBeTrue();
});

it('makes a field private that holds only its pages\' own files', function (): void {
    $own = pageGalleryUpload($this->alphaId);
    keepGallery($this->alphaId, [$own]);

    lynx()->fields->update('gallery', ['settings' => ['max_files' => 3, 'private' => true]]);

    expect(Storage::disk('local')->exists(app(MediaPaths::class)->path($own['file'])))->toBeTrue();
});

it('refuses for a page file shared with another page, which became a library file', function (): void {
    $own = pageGalleryUpload($this->alphaId);
    keepGallery($this->alphaId, [$own]);
    keepGallery($this->betaId, [$own]);

    expect(DB::table(MediaTables::MEDIA)->where('path', $own['file'])->value('home_page_id'))->toBeNull()
        ->and(fn () => lynx()->fields->update('gallery', ['settings' => ['max_files' => 3, 'private' => true]]))
        ->toThrow(ValidationException::class);
});

it('allows changing other settings of a field holding library files', function (): void {
    keepGallery($this->alphaId, [$this->library]);

    lynx()->fields->update('gallery', ['settings' => ['max_files' => 5]]);

    expect(lynx()->fields->get('gallery')->config()['max_files'] ?? null)->toBe(5);
});

/** The refusal's message for making the gallery private. */
function privateRefusal(): string
{
    try {
        lynx()->fields->update('gallery', ['settings' => ['max_files' => 3, 'private' => true]]);
    } catch (ValidationException $exception) {
        return (string) collect($exception->errors())->flatten()->first();
    }

    return '';
}

it('names each library file and the pages that hold it', function (): void {
    keepGallery($this->alphaId, [$this->library]);
    keepGallery($this->betaId, [$this->library]);

    expect(privateRefusal())->toContain('harbor.jpg')->toContain('Alpha')->toContain('Beta');
});

it('names a few files and counts the others', function (): void {
    $entries = [];

    foreach (['one.jpg', 'two.jpg', 'three.jpg', 'four.jpg', 'five.jpg'] as $name) {
        $entry = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(10, 10)), 'filename' => $name])->value;
        unset($entry['id']);
        $entries[] = $entry;
    }

    lynx()->fields->update('gallery', ['settings' => ['max_files' => 5]]);
    keepGallery($this->alphaId, $entries);
    $message = privateRefusal();

    // Sorted by name: five, four and one are named; three and two are counted.
    expect($message)->toContain('five.jpg')->toContain('four.jpg')->toContain('one.jpg')->not->toContain('three.jpg')->not->toContain('two.jpg')
        ->and($message)->toContain('2');
});
