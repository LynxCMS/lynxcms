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
use LynxCms\Media\Values\Pageimage;

/**
 * A page's own Decorative choice wins over the library's, on or off, as its focus point does
 * (ADR-0162). Without one, the page reads the library's.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images');
    lynx()->templates->update('course', ['add' => ['gallery']]);
    $this->alphaId = (int) createCourses('alpha')['alpha']->id;
    $upload = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(400, 300)), 'filename' => 'border.jpg'])->value;
    $this->mediaId = (int) $upload['id'];
    unset($upload['id']);
    $this->library = $upload;
});

/** Saves the library image on alpha with these details, and reads it back. */
function decorativeImage(array $details = []): ?Pageimage
{
    lynx()->run(SavePage::class, ['id' => test()->alphaId, 'values' => ['gallery' => [['values' => $details + test()->library]]]]);

    return lynx()->pages->get(test()->alphaId)?->gallery->first();
}

it('reads the library\'s setting when the page has none', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->mediaId, 'decorative' => true]);

    expect(decorativeImage()?->isDecorative())->toBeTrue();
});

it('lets a page turn off what the library turns on', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->mediaId, 'decorative' => true]);

    expect(decorativeImage(['decorative' => false])?->isDecorative())->toBeFalse();
});

it('lets a page turn on what the library leaves off', function (): void {
    expect(decorativeImage(['decorative' => true])?->isDecorative())->toBeTrue();
});

it('goes back to the library\'s setting when the page clears its own', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->mediaId, 'decorative' => true]);
    decorativeImage(['decorative' => false]);

    expect(decorativeImage(['decorative' => null])?->isDecorative())->toBeTrue();
});

it('shows the library\'s setting until the editor sets the page\'s own, and can go back to it', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->mediaId, 'decorative' => true]);
    test()->actingAs(new GenericUser(['id' => 1]));
    $component = Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'gallery'])->call('chooseFromLibrary', [$this->mediaId]);
    $component->set('editing', $component->get('items')[0]['key']);

    expect($component->get('items')[0]['decorative'])->toBeNull()
        ->and($component->html())->toContain('data-media-decorative-source="library"');

    $component->call('toggleDecorative', 0);
    expect($component->get('items')[0]['decorative'])->toBeFalse()
        ->and($component->html())->toContain('data-media-decorative-source="own"');

    $component->call('inheritDecorative', 0);
    expect($component->get('items')[0]['decorative'])->toBeNull();
});

it('sends a cleared setting to pages.save so the stored one goes', function (): void {
    $values = app(MediaConverter::class)->fromForm([['key' => 'k', 'file' => '1/a.jpg', 'decorative' => null]])[0]['values'];

    expect($values)->toHaveKey('decorative')
        ->and($values['decorative'])->toBeNull();
});
