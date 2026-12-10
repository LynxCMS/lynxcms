<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Actions\UpdateMedia;
use LynxCms\Media\Values\Pageimage;

/**
 * A page that uses a library file reads each detail from its own value first, then from the
 * library row, per language along the chain (ADR-0162). Nothing is copied into the page.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['tags' => ['hero', 'news']]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    $this->alphaId = (int) createCourses('alpha')['alpha']->id;
    $upload = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(400, 300)), 'filename' => 'harbor.jpg'])->value;
    $this->mediaId = (int) $upload['id'];
    unset($upload['id']);
    $this->library = $upload;
    lynx()->run(UpdateMedia::class, ['id' => $this->mediaId, 'alt' => ['default' => 'A harbor', 'pt' => 'Um porto'], 'description' => ['default' => 'At dawn'], 'tags' => ['hero'], 'focus' => ['x' => 20, 'y' => 30, 'zoom' => 0]]);
});

/** @param  array<string, mixed>  $details */
function galleryImage(array $details = []): ?Pageimage
{
    lynx()->run(SavePage::class, ['id' => test()->alphaId, 'values' => ['gallery' => [['values' => $details + test()->library]]]]);

    return lynx()->pages->get(test()->alphaId)?->gallery->first();
}

it('reads a library file\'s details from its row when the page has none', function (): void {
    $image = galleryImage();

    expect($image?->alt())->toBe('A harbor')
        ->and($image?->description())->toBe('At dawn')
        ->and($image?->tags())->toBe(['hero'])
        ->and($image?->focus())->toBe(['x' => 20, 'y' => 30, 'zoom' => 0])
        ->and(lynx()->language('pt', fn (): string => (string) lynx()->pages->get(test()->alphaId)?->gallery->first()?->alt()))->toBe('Um porto');
});

it('reads the page\'s own details first', function (): void {
    $image = galleryImage(['alt' => ['default' => 'Our harbor'], 'tags' => ['news'], 'focus' => ['x' => 70, 'y' => 60, 'zoom' => 10]]);

    expect($image?->alt())->toBe('Our harbor')
        ->and($image?->tags())->toBe(['news'])
        ->and($image?->focus())->toBe(['x' => 70, 'y' => 60, 'zoom' => 10]);
});

it('keeps a page\'s own focus point, also in the center', function (): void {
    expect(galleryImage(['focus' => ['x' => 50, 'y' => 50, 'zoom' => 0]])?->focus())->toBe(['x' => 50, 'y' => 50, 'zoom' => 0]);
});

it('goes back to the library\'s focus point when the page clears its own', function (): void {
    galleryImage(['focus' => ['x' => 70, 'y' => 60, 'zoom' => 0]]);
    $key = array_first(lynx()->pages->get($this->alphaId)->rawValuesOf('gallery'))[0]['key'];

    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['key' => $key, 'values' => ['focus' => null] + $this->library]]]]);

    expect(lynx()->pages->get($this->alphaId)?->gallery->first()?->focus())->toBe(['x' => 20, 'y' => 30, 'zoom' => 0]);
});

it('falls back per language: the row\'s text for a language the page leaves empty', function (): void {
    galleryImage(['alt' => ['default' => 'Our harbor']]);

    expect(lynx()->language('pt', fn (): string => (string) lynx()->pages->get(test()->alphaId)?->gallery->first()?->alt()))->toBe('Um porto');
});

it('follows a change to the library row on the next read', function (): void {
    galleryImage();

    lynx()->run(UpdateMedia::class, ['id' => $this->mediaId, 'alt' => ['default' => 'A quiet harbor'], 'decorative' => true]);

    expect(lynx()->pages->get($this->alphaId)?->gallery->first()?->alt())->toBe('')
        ->and(lynx()->pages->get($this->alphaId)?->gallery->first()?->isDecorative())->toBeTrue();
});

it('copies nothing into the page\'s value', function (): void {
    galleryImage();

    $stored = lynx()->pages->get($this->alphaId)?->gallery->first()?->stored();
    expect($stored)->not->toHaveKey('alt')
        ->and($stored)->not->toHaveKey('tags');
});

it('reads the rows of every file in a field with one query', function (): void {
    $second = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(40, 30)), 'filename' => 'pier.jpg'])->value;
    unset($second['id']);
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $this->library], ['values' => $second]]]]);
    $page = lynx()->pages->get($this->alphaId);

    DB::enableQueryLog();
    array_map(fn (Pageimage $image): string => $image->alt(), $page?->gallery->all() ?? []);
    $queries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'lynx_media'))->count();

    expect($queries)->toBe(2); // the rows, then their texts
});
