<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Admin\Livewire\FieldForm;
use LynxCms\Admin\Livewire\PageEditor;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Admin\Livewire\MediaField;
use LynxCms\Media\Admin\MediaConverter;

/*
 * The page editor's file details (ADR-0160): alt text per language, the decorative switch, and
 * the fields the media field lists, saved through MediaConverter and cleared again.
 */

beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('copyright', 'text');
    lynx()->fields->add('caption', 'textarea', translatable: true);
    lynx()->fields->add('gallery', 'images', settings: ['fields' => [['name' => 'copyright'], ['name' => 'caption']]]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    ['alpha' => $alpha] = createCourses('alpha');
    $this->alphaId = (int) $alpha->id;
    $entry = lynx()->run(StoreMedia::class, ['page' => $this->alphaId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(300, 200)), 'filename' => 'a.jpg'])->value;
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $entry + ['alt' => 'Old', 'description' => 'Long', 'decorative' => true, 'copyright' => 'AP', 'caption' => ['default' => 'Dawn', 'pt' => 'Amanhecer']]]]]]);
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** @return array<string, mixed> */
function editedPicture(): array
{
    return (array) (lynx()->pages->get(test()->alphaId)?->getUnformatted('gallery')[0]['values'] ?? []);
}

it('saves alt text, the decorative switch and a file\'s fields from the page editor', function (): void {
    Livewire::test(PageEditor::class, ['pageId' => $this->alphaId])
        ->set('values.gallery.default.0.alt.pt', 'Um porto')
        ->set('values.gallery.default.0.fields.copyright.default', 'Reuters')
        ->set('values.gallery.default.0.fields.caption.pt', 'Manhã')
        ->call('save')
        ->assertHasNoErrors();

    expect(editedPicture())->toMatchArray([
        'alt' => ['default' => 'Old', 'pt' => 'Um porto'],
        'decorative' => true,
        'copyright' => 'Reuters',
        'caption' => ['default' => 'Dawn', 'pt' => 'Manhã'],
    ]);
});

it('clears alt text, a description and a file\'s fields, and keeps the decorative switch off as the page\'s own', function (): void {
    Livewire::test(PageEditor::class, ['pageId' => $this->alphaId])
        ->set('values.gallery.default.0.alt.default', '')
        ->set('values.gallery.default.0.description.default', '')
        ->set('values.gallery.default.0.decorative', false)
        ->set('values.gallery.default.0.fields.copyright.default', '')
        ->set('values.gallery.default.0.fields.caption.pt', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(editedPicture())->not->toHaveKeys(['alt', 'description', 'copyright'])
        ->and(editedPicture()['decorative'] ?? null)->toBeFalse()
        ->and(editedPicture()['caption'] ?? null)->toBe(['default' => 'Dawn']);
});

it('shows the inputs of a file\'s fields in its details', function (): void {
    $items = app(MediaConverter::class)->toForm(lynx()->pages->get($this->alphaId)?->getUnformatted('gallery'), lynx()->fields->get('gallery'));

    Livewire::test(MediaField::class, ['items' => $items, 'pageId' => $this->alphaId, 'field' => 'gallery'])
        ->set('editing', $items[0]['key'])
        ->assertSeeHtml('wire:model="items.0.alt.default"')
        ->assertSeeHtml('wire:click="toggleDecorative(0)"')
        ->assertSeeHtml('items.0.fields.copyright.default')
        ->assertSeeHtml('items.0.fields.caption.pt');
});

it('lists the fields each file has in the field form, without limits or repeaters', function (): void {
    lynx()->fields->add('credits', 'repeater', settings: ['fields' => [['name' => 'copyright']]]);

    Livewire::test(FieldForm::class, ['field' => 'gallery'])
        ->assertViewHas('sections', fn (array $sections): bool => in_array('builder', $sections, true) && ! in_array('limits', $sections, true))
        ->assertViewHas('subfieldChoices', fn (array $choices): bool => isset($choices['summary']) && ! isset($choices['credits']) && ! isset($choices['gallery']))
        ->call('addSubfield', 'fields', 'credits')
        ->call('removeSubfield', 'fields', 'copyright')
        ->call('addSubfield', 'fields', 'summary')
        ->call('save')
        ->assertHasNoErrors();

    expect(lynx()->fields->get('gallery')->config()['fields'])->toBe([['name' => 'caption'], ['name' => 'summary']]);
});
