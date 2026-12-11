<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Admin\Livewire\MediaField;
use LynxCms\Media\Admin\MediaConverter;
use LynxCms\Media\MediaTables;

/**
 * Stored names are a slug of the uploaded name plus random characters, for page and library files
 * alike, so no address can be guessed; the name the file was uploaded with is kept to show.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    $this->pageId = (int) createCourses('alpha')['alpha']->id;
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** Uploads a JPEG for the page's gallery and saves it there; returns the entry's values. */
function namedPageUpload(int $pageId, string $filename): array
{
    $values = lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(20, 20)), 'filename' => $filename])->value;
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => ['gallery' => [['values' => $values]]]]);

    return $values;
}

it('stores a page file under a slug with random characters and keeps the uploaded name', function (): void {
    $values = namedPageUpload($this->pageId, 'Harbor at Dawn.JPG');

    expect($values['file'])->toMatch('#^'.$this->pageId.'/harbor-at-dawn-[a-z0-9]{16}\.jpg$#')
        ->and($values['name'])->toBe('Harbor at Dawn.JPG')
        ->and(lynx()->pages->get((string) $this->pageId)->gallery->first()->name())->toBe('Harbor at Dawn.JPG');
});

it('stores a library file under a slug with random characters and keeps the uploaded name', function (): void {
    $values = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(20, 20)), 'filename' => 'Harbor at Dawn.jpg'])->value;

    expect($values['file'])->toMatch('#^library/'.$values['id'].'/harbor-at-dawn-[a-z0-9]{16}\.jpg$#')
        ->and(DB::table(MediaTables::MEDIA)->where('id', $values['id'])->value('name'))->toBe('Harbor at Dawn.jpg');
});

it('names a page file\'s library row with the uploaded name', function (): void {
    $values = namedPageUpload($this->pageId, 'Harbor at Dawn.jpg');

    expect(DB::table(MediaTables::MEDIA)->where('path', $values['file'])->value('name'))->toBe('Harbor at Dawn.jpg');
});

it('keeps only the base name, without control characters', function (): void {
    $values = namedPageUpload($this->pageId, "../../secret\u{0007}plan.jpg");

    expect($values['name'])->toBe('secretplan.jpg')
        ->and($values['file'])->toMatch('#^'.$this->pageId.'/secretplan-[a-z0-9]{16}\.jpg$#');
});

it('reads the stored name for a file saved without one', function (): void {
    $values = namedPageUpload($this->pageId, 'harbor.jpg');
    unset($values['name']);
    lynx()->run(SavePage::class, ['id' => $this->pageId, 'values' => ['gallery' => [['values' => $values]]]]);

    expect(lynx()->pages->get((string) $this->pageId)->gallery->first()->name())->toBe(basename($values['file']));
});

it('shows the uploaded name in the page editor', function (): void {
    namedPageUpload($this->pageId, 'Harbor at Dawn.jpg');
    $items = app(MediaConverter::class)->toForm(lynx()->pages->get((string) $this->pageId)?->getUnformatted('gallery'));

    Livewire::test(MediaField::class, ['pageId' => $this->pageId, 'field' => 'gallery', 'items' => $items])
        ->assertSeeHtml('title="Harbor at Dawn.jpg"');
});

it('names a file chosen from the library with its library name', function (): void {
    $id = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(20, 20)), 'filename' => 'Harbor at Dawn.jpg'])->value['id'];

    $items = Livewire::test(MediaField::class, ['pageId' => $this->pageId, 'field' => 'gallery'])->call('chooseFromLibrary', [$id])->get('items');

    expect($items[0]['name'])->toBe('Harbor at Dawn.jpg');
});
