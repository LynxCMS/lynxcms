<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Roles\AssignRoles;
use LynxCms\Core\Actions\Roles\SaveRole;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Actions\UpdateMedia;
use LynxCms\Media\Admin\Livewire\LibraryPicker;
use LynxCms\Media\Admin\Livewire\MediaField;
use LynxCms\Media\Admin\MediaConverter;

/**
 * Choose from library: a media field's dialog lists the files the editor may see that the field
 * takes, and adds the chosen ones to the field (ADR-0162, ADR-0163).
 */
beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 2]);
    lynx()->fields->add('recordings', 'files', settings: ['extensions' => 'mp3']);
    lynx()->fields->add('slides', 'images', settings: ['private' => true]);
    lynx()->fields->add('posters', 'images', settings: ['per_language' => true]);
    lynx()->templates->update('course', ['add' => ['gallery', 'recordings', 'slides', 'posters']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta');
    $this->alphaId = (int) $alpha->id;
    $this->betaId = (int) $beta->id;
    $this->photo = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(400, 300)), 'filename' => 'harbor.jpg'])->value['id'];
    $this->audio = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp3Audio()), 'filename' => 'interview.mp3'])->value['id'];
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** The ids of the files a picker lists. */
function pickerFiles(string $html): array
{
    preg_match_all('/data-picker-file="(\d+)"/', $html, $matches);

    return array_map(intval(...), $matches[1]);
}

/** Signs in user 5 with a role with these grants; user 1 is the superuser the admin needs first. */
function pickerRole(array $grants): void
{
    lynx()->run(AssignRoles::class, ['user' => '1', 'roles' => ['superuser']]);
    lynx()->run(SaveRole::class, ['name' => 'picker', 'grants' => $grants]);
    lynx()->run(AssignRoles::class, ['user' => '5', 'roles' => ['picker']]);
    test()->actingAs(new GenericUser(['id' => 5]));
}

it('lists only images for an images field', function (): void {
    $html = Livewire::test(LibraryPicker::class, ['field' => 'gallery', 'owner' => 'f1'])->html();

    expect(pickerFiles($html))->toBe([$this->photo]);
});

it('lists only the extensions a files field takes', function (): void {
    $html = Livewire::test(LibraryPicker::class, ['field' => 'recordings', 'owner' => 'f1'])->html();

    expect(pickerFiles($html))->toBe([$this->audio]);
});

it('lists other pages\' files the editor may view and no library files without media.view', function (): void {
    $pageFile = lynx()->run(StoreMedia::class, ['page' => $this->betaId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(40, 30)), 'filename' => 'still.jpg'])->value;
    lynx()->run(SavePage::class, ['id' => $this->betaId, 'values' => ['gallery' => [['values' => $pageFile]]]]);
    pickerRole([['permission' => 'admin.access'], ['permission' => 'pages.view'], ['permission' => 'pages.edit']]);

    $ids = pickerFiles(Livewire::test(LibraryPicker::class, ['field' => 'gallery', 'owner' => 'f1'])->html());

    expect($ids)->toHaveCount(1)
        ->and($ids)->not->toContain($this->photo);
});

it('selects up to the files the field still takes', function (): void {
    $second = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(40, 30)), 'filename' => 'pier.jpg'])->value['id'];

    Livewire::test(LibraryPicker::class, ['field' => 'gallery', 'owner' => 'f1', 'remaining' => 1])
        ->call('toggle', $this->photo)
        ->call('toggle', $second)
        ->assertSet('selected', [$this->photo]);
});

it('hands the chosen files to its field', function (): void {
    Livewire::test(LibraryPicker::class, ['field' => 'gallery', 'owner' => 'f1'])
        ->call('toggle', $this->photo)
        ->call('choose')
        ->assertDispatched('library-chosen-f1', ids: [$this->photo]);
});

it('adds a chosen file with its row\'s facts', function (): void {
    $component = Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'gallery'])
        ->call('chooseFromLibrary', [$this->photo]);

    $item = $component->get('items')[0] ?? [];
    expect($component->get('items'))->toHaveCount(1)
        ->and($item)->toMatchArray(['mime' => 'image/jpeg', 'width' => 400, 'height' => 300])
        ->and($item['bytes'])->toBeGreaterThan(0)
        ->and($item['file'])->toStartWith('library/'.$this->photo.'/');
});

it('adds a chosen file in the open language tab', function (): void {
    $component = Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'posters'])
        ->set('language', 'pt')
        ->call('pick', 'language')
        ->call('chooseFromLibrary', [$this->photo]);

    expect($component->get('items')[0]['language'])->toBe('pt');
});

it('adds nothing the editor may not see, of the wrong type, or past the field\'s maximum', function (): void {
    $third = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(40, 30)), 'filename' => 'c.jpg'])->value['id'];
    $fourth = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(40, 30)), 'filename' => 'd.jpg'])->value['id'];

    $component = Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'gallery'])
        ->call('chooseFromLibrary', [$this->audio, $this->photo, $third, $fourth]);

    expect(array_column($component->get('items'), 'file'))->toHaveCount(2);

    pickerRole([['permission' => 'admin.access'], ['permission' => 'pages.view'], ['permission' => 'pages.edit']]);
    expect(Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'gallery'])->call('chooseFromLibrary', [$this->photo])->get('items'))->toBe([]);
});

it('offers the library on public fields only', function (): void {
    expect(Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'gallery'])->html())->toContain('data-media-choose')
        ->and(Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'slides'])->html())->not->toContain('data-media-choose');
});

it('shows the library\'s focus point until the editor sets one, and can go back to it', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->photo, 'focus' => ['x' => 20, 'y' => 30, 'zoom' => 0]]);
    $component = Livewire::test(MediaField::class, ['pageId' => $this->alphaId, 'field' => 'gallery'])
        ->call('chooseFromLibrary', [$this->photo]);
    $key = $component->get('items')[0]['key'];

    $component->set('editing', $key);
    expect($component->get('items')[0]['focus'])->toBeNull()
        ->and($component->html())->toContain('data-media-focus-source="library"');

    $component->call('focus', 0, 50, 50);
    expect($component->get('items')[0]['focus'])->toBe(['x' => 50, 'y' => 50, 'zoom' => 0])
        ->and($component->html())->toContain('data-media-focus-source="own"');

    $component->call('inheritFocus', 0);
    expect($component->get('items')[0]['focus'])->toBeNull();
});

it('sends a cleared focus point to pages.save so the stored one goes', function (): void {
    $values = app(MediaConverter::class)->fromForm([['key' => 'a', 'file' => 'library/1/a.jpg', 'focus' => null]]);

    expect($values[0]['values'])->toHaveKey('focus')
        ->and($values[0]['values']['focus'])->toBeNull();
});
