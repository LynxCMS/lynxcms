<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Actions\UpdateMedia;
use LynxCms\Media\Admin\Livewire\MediaField;
use LynxCms\Media\Admin\MediaConverter;

/**
 * A library file's alt text and description show as placeholders in the page editor while the page
 * leaves them empty, as they are what the page reads then (ADR-0162).
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images');
    lynx()->templates->update('course', ['add' => ['gallery']]);
    $this->alphaId = (int) createCourses('alpha')['alpha']->id;
    $this->photo = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(400, 300)), 'filename' => 'harbor.jpg'])->value['id'];
    lynx()->run(UpdateMedia::class, ['id' => $this->photo, 'alt' => ['default' => 'Library alt'], 'description' => ['default' => 'Library description']]);
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** The editor with the first file's details open. */
function openedDetails(array $ids): string
{
    $component = Livewire::test(MediaField::class, ['pageId' => test()->alphaId, 'field' => 'gallery'])->call('chooseFromLibrary', $ids);

    return $component->set('editing', $component->get('items')[0]['key'])->html();
}

it('shows the library\'s alt text and description as placeholders', function (): void {
    $html = openedDetails([$this->photo]);

    expect($html)->toContain('placeholder="Library alt"')
        ->and($html)->toContain('placeholder="Library description"')
        ->and(substr_count($html, 'data-media-library-text'))->toBe(2);
});

it('shows the library\'s text for a language without one of its own as the default language\'s', function (): void {
    expect(substr_count(openedDetails([$this->photo]), 'placeholder="Library alt"'))->toBe(2);
});

it('shows no placeholder for a page\'s own file', function (): void {
    $own = lynx()->run(StoreMedia::class, ['page' => $this->alphaId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(40, 30)), 'filename' => 'own.jpg'])->value;
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $own]]]]);
    $items = app(MediaConverter::class)->toForm(lynx()->pages->get($this->alphaId)?->getUnformatted('gallery'));
    $component = Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'gallery', 'items' => $items]);
    $component->set('editing', $component->get('items')[0]['key']);

    expect($component->html())->not->toContain('data-media-library-text')->and($component->html())->not->toContain('Library description');
});
