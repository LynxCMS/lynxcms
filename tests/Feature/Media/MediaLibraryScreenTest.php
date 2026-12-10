<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Admin\Navigation;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Roles\AssignRoles;
use LynxCms\Core\Actions\Roles\SaveRole;
use LynxCms\Media\Actions\SaveMediaFolder;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Actions\UpdateMedia;
use LynxCms\Media\Admin\Livewire\MediaLibrary;
use LynxCms\Media\Images\ImageLimits;
use LynxCms\Media\MediaTables;

/**
 * The media library screen (ADR-0161): folders, files, filters and uploads.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** Stores a library file; returns its row id. */
function screenFile(string $filename, ?int $folder = null): int
{
    return (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(30, 20)), 'filename' => $filename, 'folder' => $folder])->value['id'];
}

it('opens the library and lists it in the sidebar', function (): void {
    expect(array_column(app(Navigation::class)->items(), 'route'))->toContain('lynx.admin.media');
    $this->get(route('lynx.admin.media'))->assertOk()->assertSeeLivewire(MediaLibrary::class);
});

it('keeps the library from users without media.view', function (): void {
    lynx()->run(SaveRole::class, ['name' => 'editor', 'grants' => [['permission' => 'admin.access'], ['permission' => 'pages.view']]]);
    lynx()->run(AssignRoles::class, ['user' => '1', 'roles' => ['superuser']]);
    lynx()->run(AssignRoles::class, ['user' => '3', 'roles' => ['editor']]);
    $this->actingAs(new GenericUser(['id' => 3]));

    expect(array_column(app(Navigation::class)->items(), 'route'))->not->toContain('lynx.admin.media');
    $this->get(route('lynx.admin.media'))->assertForbidden();
});

it('shows a folder\'s folders and files, and opens a folder', function (): void {
    $press = (int) lynx()->run(SaveMediaFolder::class, ['name' => 'Press'])->value['id'];
    $kits = (int) lynx()->run(SaveMediaFolder::class, ['name' => 'Kits', 'parent' => $press])->value['id'];
    $top = screenFile('top.jpg');
    $logo = screenFile('logo.jpg', $press);

    Livewire::test(MediaLibrary::class)
        ->assertSeeHtml('data-media-folder="'.$press.'"')->assertDontSeeHtml('data-media-folder="'.$kits.'"')
        ->assertSeeHtml('data-media-file="'.$top.'"')->assertDontSeeHtml('data-media-file="'.$logo.'"')
        ->call('openFolder', $press)
        ->assertSeeHtml('data-media-folder="'.$kits.'"')->assertSeeHtml('data-media-file="'.$logo.'"')->assertDontSeeHtml('data-media-file="'.$top.'"');
});

it('finds files by search, type and Unused', function (): void {
    $harbor = screenFile('harbor.jpg');
    $bridge = screenFile('bridge.jpg');

    Livewire::test(MediaLibrary::class)
        ->set('search', 'harb')->assertSeeHtml('data-media-file="'.$harbor.'"')->assertDontSeeHtml('data-media-file="'.$bridge.'"')
        ->set('search', '')->set('type', 'documents')->assertDontSeeHtml('data-media-file="'.$harbor.'"')
        ->set('type', 'images')->set('isUnused', true)->assertSeeHtml('data-media-file="'.$bridge.'"');
});

it('narrows the list to images without alt text', function (): void {
    $described = screenFile('described.jpg');
    $bare = screenFile('bare.jpg');
    lynx()->run(UpdateMedia::class, ['id' => $described, 'alt' => ['default' => 'A harbor']]);

    Livewire::test(MediaLibrary::class)->set('isMissingAlt', true)
        ->assertSeeHtml('data-media-file="'.$bare.'"')->assertDontSeeHtml('data-media-file="'.$described.'"');
});

it('uploads files into the open folder', function (): void {
    $press = (int) lynx()->run(SaveMediaFolder::class, ['name' => 'Press'])->value['id'];

    Livewire::test(MediaLibrary::class)
        ->call('openFolder', $press)
        ->set('uploads', [UploadedFile::fake()->createWithContent('logo.jpg', jpeg(40, 40))])
        ->assertHasNoErrors()->assertDispatched('close-dialog-media-upload');

    expect(DB::table(MediaTables::MEDIA)->where('folder_id', $press)->value('name'))->toBe('logo.jpg');
});

it('offers a full-size view of images in the grid and the list', function (string $view): void {
    $photo = screenFile('harbor.jpg');
    $document = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode('%PDF-1.4 x'), 'filename' => 'brochure.pdf'])->value['id'];

    Livewire::test(MediaLibrary::class)->set('view', $view)
        ->assertSeeHtml('data-media-zoom="'.$photo.'"')
        ->assertDontSeeHtml('data-media-zoom="'.$document.'"')
        ->assertSeeHtml('data-media-viewer');
})->with(['grid', 'list']);

it('scales large images down in the browser before uploading them', function (): void {
    Livewire::test(MediaLibrary::class)
        ->assertSeeHtml('data-shrink-max-width="'.ImageLimits::DEFAULT_MAX_SIDE.'"')
        ->assertSeeHtml('data-shrink-max-height="'.ImageLimits::DEFAULT_MAX_SIDE.'"')
        ->assertSeeHtml('data-shrink-quality="'.ImageLimits::quality().'"');
});

it('keeps the upload dialog open to show a refused file', function (): void {
    Livewire::test(MediaLibrary::class)
        ->set('uploads', [UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;')])
        ->assertHasErrors('uploads')->assertNotDispatched('close-dialog-media-upload');
});

it('shows in the list whether each image has alt text', function (): void {
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    $alpha = (int) createCourses('alpha')['alpha']->id;
    $described = screenFile('described.jpg');
    $bare = screenFile('bare.jpg');
    $decorative = screenFile('decorative.jpg');
    lynx()->run(UpdateMedia::class, ['id' => $described, 'alt' => ['pt' => 'Um porto']]);
    lynx()->run(UpdateMedia::class, ['id' => $decorative, 'decorative' => true]);
    $document = (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode('%PDF-1.4 x'), 'filename' => 'brochure.pdf'])->value['id'];
    $entry = lynx()->run(StoreMedia::class, ['page' => $alpha, 'field' => 'gallery', 'base64' => base64_encode(jpeg(20, 20)), 'filename' => 'still.jpg'])->value;
    lynx()->run(SavePage::class, ['id' => $alpha, 'values' => ['gallery' => [['values' => $entry + ['alt' => ['default' => 'A still']]]]]]);
    $pageFile = (int) DB::table(MediaTables::MEDIA)->where('path', $entry['file'])->value('id');

    Livewire::test(MediaLibrary::class)->set('view', 'list')
        ->assertSeeHtml('data-media-alt="'.$described.':set"')
        ->assertSeeHtml('data-media-alt="'.$bare.':missing"')
        ->assertSeeHtml('data-media-alt="'.$decorative.':decorative"')
        ->assertSeeHtml('data-media-alt="'.$pageFile.':set"')
        ->assertSeeHtml('data-media-alt="'.$document.':none"');
});

it('adds, renames and deletes folders', function (): void {
    $component = Livewire::test(MediaLibrary::class)->set('folderName', 'Press')->call('saveFolder');
    $press = (int) DB::table(MediaTables::FOLDERS)->where('name', 'Press')->value('id');

    $component->call('openFolder', $press)->call('editFolder')->set('folderName', 'Press kits')->call('saveFolder');
    expect(DB::table(MediaTables::FOLDERS)->where('id', $press)->value('name'))->toBe('Press kits');

    $component->call('deleteFolder')->assertSet('folder', null);
    expect(DB::table(MediaTables::FOLDERS)->count())->toBe(0);
});

it('shows a refused folder name next to its input', function (): void {
    lynx()->run(SaveMediaFolder::class, ['name' => 'Press']);

    Livewire::test(MediaLibrary::class)->set('folderName', 'press')->call('saveFolder')->assertHasErrors('folderName');
});

it('pages through a large folder', function (): void {
    foreach (range(1, MediaLibrary::PAGE_SIZE + 1) as $number) {
        screenFile("file-{$number}.jpg");
    }
    $first = (int) DB::table(MediaTables::MEDIA)->orderBy('id')->value('id');

    Livewire::test(MediaLibrary::class)
        ->assertDontSeeHtml('data-media-file="'.$first.'"')
        ->call('goToPage', 2)->assertSeeHtml('data-media-file="'.$first.'"');
});
