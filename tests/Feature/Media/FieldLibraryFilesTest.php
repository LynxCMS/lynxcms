<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Admin\AdminSlots;
use LynxCms\Admin\Livewire\FieldForm;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;

/*
 * The field screen lists the library files a public media field holds, under its private switch,
 * with links to the pages holding each one, so they can be removed before the field turns
 * private (fields.update refuses it while they are there).
 */

beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    ['alpha' => $alpha] = createCourses('alpha');
    $this->alphaId = (int) $alpha->id;
    $library = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(40, 30)), 'filename' => 'harbor.jpg'])->value;
    unset($library['id']);
    $this->library = $library;
    $this->actingAs(new GenericUser(['id' => 1]));
});

function holdLibraryFile(): void
{
    lynx()->run(SavePage::class, ['id' => test()->alphaId, 'values' => ['gallery' => [['values' => test()->library]]]]);
}

it('lists the field\'s library files with links to their pages', function (): void {
    holdLibraryFile();

    Livewire::test(FieldForm::class, ['field' => 'gallery'])
        ->assertSeeHtml('data-field-library-files')
        ->assertSee('harbor.jpg')
        ->assertSeeHtml('href="'.e(route('lynx.admin.pages.edit', ['page' => $this->alphaId])));
});

it('lists nothing while the field holds no library file', function (): void {
    Livewire::test(FieldForm::class, ['field' => 'gallery'])->assertDontSeeHtml('data-field-library-files');
});

it('lists nothing for a private field, which holds no library file', function (): void {
    lynx()->fields->add('handouts', 'files', settings: ['private' => true]);

    Livewire::test(FieldForm::class, ['field' => 'handouts'])->assertDontSeeHtml('data-field-library-files');
});

it('lists nothing while a field is being created', function (): void {
    Livewire::test(FieldForm::class)->set('type', 'images')->assertDontSeeHtml('data-field-library-files');
});

it('gives the views of a slot without a page', function (): void {
    $slots = new AdminSlots;
    $slots->addView('field.setting', 'one');
    $slots->addView('field.setting', 'two');

    expect($slots->viewsOf(AdminSlots::FIELD_SETTING))->toBe(['one', 'two']);
});
