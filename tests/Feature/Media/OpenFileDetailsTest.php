<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Admin\Livewire\MediaField;
use LynxCms\Media\Admin\MediaConverter;

/*
 * A field address that names a file's item key (FieldAddress, ADR-0145) opens that file's details
 * in the page editor, as it opens a repeater item: the editor dispatches lynx-open-item, and the
 * media field holding the key opens its details.
 */

beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** The gallery's form items on alpha after saving these files there. */
function galleryItems(int $pageId, array $entries): array
{
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => ['gallery' => $entries]]);

    return app(MediaConverter::class)->toForm(lynx()->pages->get($pageId)?->getUnformatted('gallery'), lynx()->fields->get('gallery'));
}

function galleryUpload(int $pageId, string $name = 'harbor.jpg'): array
{
    return lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(30, 20)), 'filename' => $name])->value;
}

it('opens the details of the file an address names', function (): void {
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    $alphaId = (int) createCourses('alpha')['alpha']->id;
    $items = galleryItems($alphaId, [['values' => galleryUpload($alphaId)], ['values' => galleryUpload($alphaId, 'dock.jpg')]]);

    Livewire::test(MediaField::class, ['items' => $items, 'pageId' => $alphaId, 'field' => 'gallery'])
        ->assertSeeHtml('data-item-key="'.$items[1]['key'].'"')
        ->assertSeeHtml('lynx-open-item')
        ->call('openDetails', $items[1]['key'])
        ->assertSet('editing', $items[1]['key']);
});

it('ignores a key the field does not hold', function (): void {
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    $alphaId = (int) createCourses('alpha')['alpha']->id;
    $items = galleryItems($alphaId, [['values' => galleryUpload($alphaId)]]);

    Livewire::test(MediaField::class, ['items' => $items, 'pageId' => $alphaId, 'field' => 'gallery'])
        ->call('openDetails', '01ZZZZZZZZZZZZZZZZZZZZZZZZ')
        ->assertSet('editing', null);
});

it('shows the language tab of a file for one language', function (): void {
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3, 'per_language' => true]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    $alphaId = (int) createCourses('alpha')['alpha']->id;
    $items = galleryItems($alphaId, [['values' => galleryUpload($alphaId) + ['language' => 'pt']]]);

    Livewire::test(MediaField::class, ['items' => $items, 'pageId' => $alphaId, 'field' => 'gallery'])
        ->call('openDetails', $items[0]['key'])
        ->assertSet('editing', $items[0]['key'])
        ->assertSet('language', 'pt');
});
