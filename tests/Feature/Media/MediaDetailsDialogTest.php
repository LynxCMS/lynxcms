<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Roles\AssignRoles;
use LynxCms\Core\Actions\Roles\SaveRole;
use LynxCms\Media\Actions\SaveMediaFolder;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Admin\Livewire\MediaDetails;
use LynxCms\Media\MediaTables;

/**
 * The library's details dialog (ADR-0162, ADR-0163): a file's facts, its details for library
 * files, where it is used, and deleting it.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta');
    $this->alphaId = (int) $alpha->id;
    $this->betaId = (int) $beta->id;
    $this->libraryId = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(30, 20)), 'filename' => 'harbor.jpg'])->value['id'];
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** A file uploaded for a page and saved there; returns its row id. */
function dialogPageFile(int $pageId): int
{
    $entry = lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(20, 20)), 'filename' => 'still.jpg'])->value;
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => ['gallery' => [['values' => $entry]]]]);

    return (int) DB::table(MediaTables::MEDIA)->where('path', $entry['file'])->value('id');
}

/** Saves a stored file on another page's gallery too, as the console may. */
function useOnAnotherPage(int $pageId, int $mediaId): void
{
    $row = DB::table(MediaTables::MEDIA)->find($mediaId);
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => ['gallery' => [['values' => ['file' => $row->path, 'bytes' => $row->bytes, 'mime' => $row->mime]]]]]);
}

it('sets a library image\'s focus point and saves it', function (): void {
    Livewire::test(MediaDetails::class)
        ->call('open', $this->libraryId)
        ->assertSeeHtml('data-media-focus')
        ->call('setFocus', 30.4, 120)
        ->call('save')->assertHasNoErrors();

    expect(json_decode((string) DB::table(MediaTables::MEDIA)->where('id', $this->libraryId)->value('focus'), true))
        ->toMatchArray(['x' => 30, 'y' => 100]);
});

it('offers no focus point for a page file, whose details stay on its page', function (): void {
    Livewire::test(MediaDetails::class)
        ->call('open', dialogPageFile($this->alphaId))
        ->assertDontSeeHtml('data-media-focus');
});

it('shows an image at full size from the details', function (): void {
    Livewire::test(MediaDetails::class)
        ->call('open', $this->libraryId)
        ->assertSeeHtml('data-media-zoom="'.$this->libraryId.'"')
        ->assertSeeHtml('data-media-details-viewer');
});

it('opens a library file and saves its details', function (): void {
    $folder = (int) lynx()->run(SaveMediaFolder::class, ['name' => 'Harbor'])->value['id'];

    Livewire::test(MediaDetails::class)
        ->call('open', $this->libraryId)
        ->assertSeeHtml('data-media-details="'.$this->libraryId.'"')
        ->set('alt.default', 'A harbor at dawn')->set('tags', 'hero, harbor')->set('folder', $folder)
        ->call('save')->assertHasNoErrors();

    expect(DB::table(MediaTables::MEDIA)->find($this->libraryId))->toMatchObject(['folder_id' => $folder])
        ->and(DB::table(MediaTables::TEXTS)->where('media_id', $this->libraryId)->value('alt'))->toBe('A harbor at dawn');
});

it('links a page file to its page and lets it change folder only', function (): void {
    $pageFile = dialogPageFile($this->alphaId);
    $folder = (int) lynx()->run(SaveMediaFolder::class, ['name' => 'Courses'])->value['id'];

    Livewire::test(MediaDetails::class)
        ->call('open', $pageFile)
        ->assertSeeHtml('data-media-edit-on-page')->assertDontSeeHtml('data-media-texts')
        ->set('folder', $folder)->call('save')->assertHasNoErrors();

    expect(DB::table(MediaTables::MEDIA)->where('id', $pageFile)->value('folder_id'))->toBe($folder);
});

it('lists the pages that use a file, and counts those the user may not view', function (): void {
    $betaFile = dialogPageFile($this->betaId);
    useOnAnotherPage($this->alphaId, $betaFile);
    lynx()->run(SaveRole::class, ['name' => 'beta-editor', 'grants' => [['permission' => 'admin.access'], ['permission' => 'media.view'], ['permission' => 'pages.view', 'branches' => [$this->betaId]]]]);
    lynx()->run(AssignRoles::class, ['user' => '1', 'roles' => ['superuser']]);
    lynx()->run(AssignRoles::class, ['user' => '5', 'roles' => ['beta-editor']]);
    $this->actingAs(new GenericUser(['id' => 5]));

    Livewire::test(MediaDetails::class)
        ->call('open', $betaFile)
        ->assertSeeHtml('data-media-used-on="'.$this->betaId.'"')->assertDontSeeHtml('data-media-used-on="'.$this->alphaId.'"')
        ->assertSeeHtml('data-media-used-hidden="1"');
});

it('deletes an unused file', function (): void {
    Livewire::test(MediaDetails::class)->call('open', $this->libraryId)->call('delete')->assertDispatched('media-deleted');

    expect(DB::table(MediaTables::MEDIA)->find($this->libraryId))->toBeNull();
});

it('deletes a used file only after the typed word', function (): void {
    $used = dialogPageFile($this->alphaId);

    $dialog = Livewire::test(MediaDetails::class)->call('open', $used)
        ->set('confirmation', 'delete')->call('delete')->assertHasErrors('confirmation');
    expect(DB::table(MediaTables::MEDIA)->find($used))->not->toBeNull();

    $dialog->set('confirmation', MediaDetails::CONFIRM_WORD)->call('delete')->assertHasNoErrors();
    expect(DB::table(MediaTables::MEDIA)->find($used))->toBeNull();
});

it('treats a file the user may not see as missing', function (): void {
    $pageFile = dialogPageFile($this->alphaId);
    lynx()->run(SaveRole::class, ['name' => 'beta-editor', 'grants' => [['permission' => 'admin.access'], ['permission' => 'media.view'], ['permission' => 'pages.view', 'branches' => [$this->betaId]]]]);
    lynx()->run(AssignRoles::class, ['user' => '1', 'roles' => ['superuser']]);
    lynx()->run(AssignRoles::class, ['user' => '5', 'roles' => ['beta-editor']]);
    $this->actingAs(new GenericUser(['id' => 5]));

    Livewire::test(MediaDetails::class)->call('open', $pageFile)->assertDontSeeHtml('data-media-details=');
});

it('keeps the pages that use a file and Delete in their own tab, with the count', function (): void {
    useOnAnotherPage($this->alphaId, $this->libraryId);

    Livewire::test(MediaDetails::class)
        ->call('open', $this->libraryId)
        ->assertSeeHtml('data-media-details-tab="details"')
        ->assertSeeHtml('data-media-used-count="1"')
        ->assertSeeHtmlInOrder(['data-media-details-panel="used"', 'data-media-used-on="'.$this->alphaId.'"', 'data-media-delete']);
});

it('opens a page that uses the file in a new tab', function (): void {
    useOnAnotherPage($this->alphaId, $this->libraryId);

    Livewire::test(MediaDetails::class)
        ->call('open', $this->libraryId)
        ->assertSeeHtmlInOrder(['data-media-used-on="'.$this->alphaId.'"', 'target="_blank"', 'rel="noopener"']);
});
