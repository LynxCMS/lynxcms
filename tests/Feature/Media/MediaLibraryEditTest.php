<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LynxCms\Contracts\Actions\ActionHalted;
use LynxCms\Contracts\Actions\Actor;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Core\Permissions\Role;
use LynxCms\Media\Actions\DeleteMedia;
use LynxCms\Media\Actions\SaveMediaFolder;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Actions\UpdateMedia;
use LynxCms\Media\MediaTables;

/**
 * media.update and media.delete (ADR-0162, ADR-0163): library files' details, and deleting a
 * file with a deliberate step when pages use it.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta');
    $this->alphaId = (int) $alpha->id;
    $this->betaId = (int) $beta->id;
    $this->file = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(60, 40)), 'filename' => 'harbor.jpg'])->value;
});

/** @return array<string, mixed> a file uploaded for a page's gallery */
function pageUpload(int $pageId): array
{
    return lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(20, 20)), 'filename' => 'still.jpg'])->value;
}

/** @param  array<string, mixed>  $entry */
function useOnPage(int $pageId, array $entry): int
{
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => ['gallery' => [['values' => $entry]]]]);

    return (int) DB::table(MediaTables::MEDIA)->where('path', $entry['file'])->value('id');
}

/** @param  array<string, array{branches?: list<int>}>  $grants */
function mediaActor(int $id, array $grants): Actor
{
    Role::query()->where('name', 'superuser')->firstOrFail()->assign(99);
    $role = Role::query()->create(['name' => "media-{$id}", 'label' => "Media {$id}"]);

    foreach ($grants as $permission => $scope) {
        $role->grants()->create(['permission' => $permission, 'branches' => $scope['branches'] ?? null]);
    }

    $role->assign($id);

    return Actor::user($id);
}

it('saves a library file\'s texts per language and its details', function (): void {
    $folder = lynx()->run(SaveMediaFolder::class, ['name' => 'Harbor'])->value['id'];

    lynx()->run(UpdateMedia::class, [
        'id' => $this->file['id'],
        'alt' => ['default' => 'A harbor at dawn', 'pt' => 'Um porto ao amanhecer'],
        'description' => ['default' => 'The old harbor before the bridge.'],
        'tags' => 'hero, harbor',
        'focus' => ['x' => 30, 'y' => 70, 'zoom' => 10],
        'decorative' => true,
        'folder' => $folder,
    ]);

    expect(DB::table(MediaTables::MEDIA)->find($this->file['id']))->toMatchObject(['folder_id' => $folder, 'is_decorative' => 1])
        ->and(json_decode((string) DB::table(MediaTables::MEDIA)->where('id', $this->file['id'])->value('tags'), true))->toBe(['hero', 'harbor'])
        ->and(DB::table(MediaTables::TEXTS)->where('media_id', $this->file['id'])->count())->toBe(2)
        ->and(DB::table(MediaTables::TEXTS)->where('media_id', $this->file['id'])->where('language_id', lynx()->languages->get('pt')->id)->value('alt'))->toBe('Um porto ao amanhecer');
});

it('removes a language\'s text when it is cleared and keeps what the input leaves out', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->file['id'], 'alt' => ['default' => 'Harbor', 'pt' => 'Porto'], 'tags' => ['hero']]);
    lynx()->run(UpdateMedia::class, ['id' => $this->file['id'], 'alt' => ['pt' => null]]);

    expect(DB::table(MediaTables::TEXTS)->where('media_id', $this->file['id'])->pluck('alt')->all())->toBe(['Harbor'])
        ->and(DB::table(MediaTables::MEDIA)->where('id', $this->file['id'])->value('tags'))->toBe('["hero"]');
});

it('refuses a page file, a missing file, a missing folder and a focus outside the image', function (): void {
    $pageFile = useOnPage($this->alphaId, pageUpload($this->alphaId));

    expect(fn (): ActionResult => lynx()->run(UpdateMedia::class, ['id' => $pageFile, 'tags' => 'x']))->toThrow(ValidationException::class)
        ->and(fn (): ActionResult => lynx()->run(UpdateMedia::class, ['id' => 999, 'tags' => 'x']))->toThrow(ValidationException::class)
        ->and(fn (): ActionResult => lynx()->run(UpdateMedia::class, ['id' => $this->file['id'], 'folder' => 999]))->toThrow(ValidationException::class)
        ->and(fn (): ActionResult => lynx()->run(UpdateMedia::class, ['id' => $this->file['id'], 'focus' => ['x' => 120, 'y' => 0]]))->toThrow(ValidationException::class);
});

it('moves a page file into a folder and keeps its other details on the page', function (): void {
    $pageFile = useOnPage($this->alphaId, pageUpload($this->alphaId));
    $folder = lynx()->run(SaveMediaFolder::class, ['name' => 'Courses'])->value['id'];

    lynx()->run(UpdateMedia::class, ['id' => $pageFile, 'folder' => $folder]);

    expect(DB::table(MediaTables::MEDIA)->where('id', $pageFile)->value('folder_id'))->toBe($folder)
        ->and(fn (): ActionResult => lynx()->run(UpdateMedia::class, ['id' => $pageFile, 'folder' => null, 'alt' => ['default' => 'x']]))->toThrow(ValidationException::class);

    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['title' => 'Alpha again']]);

    expect(DB::table(MediaTables::MEDIA)->where('id', $pageFile)->value('folder_id'))->toBe($folder);
});

it('refuses to move a page file for a user who cannot view its page', function (): void {
    $pageFile = useOnPage($this->alphaId, pageUpload($this->alphaId));
    $editor = mediaActor(8, ['media.view' => [], 'media.manage' => [], 'pages.view' => ['branches' => [$this->betaId]]]);

    expect(fn (): mixed => lynx()->actingAs($editor, fn (): ActionResult => lynx()->run(UpdateMedia::class, ['id' => $pageFile, 'folder' => null])))->toThrow(ValidationException::class);
});

it('changes nothing on a dry run or a rollback of an update', function (): void {
    lynx()->run(UpdateMedia::class, ['id' => $this->file['id'], 'alt' => ['default' => 'Harbor']], dryRun: true);
    lynx()->hook(UpdateMedia::class)->after(fn (): never => throw new ActionHalted('No.'));

    expect(fn (): ActionResult => lynx()->run(UpdateMedia::class, ['id' => $this->file['id'], 'alt' => ['default' => 'Harbor']]))->toThrow(ActionHalted::class)
        ->and(DB::table(MediaTables::TEXTS)->count())->toBe(0);
});

it('deletes an unused file with its row and image sizes', function (): void {
    Storage::disk('public')->put('lynx/library/'.$this->file['id'].'/'.pathinfo($this->file['file'], PATHINFO_FILENAME).'.320x320.jpg', 'size');

    lynx()->run(DeleteMedia::class, ['id' => $this->file['id']]);

    expect(DB::table(MediaTables::MEDIA)->find($this->file['id']))->toBeNull()
        ->and(Storage::disk('public')->allFiles('lynx/library'))->toBe([]);
});

it('refuses a used file until the use is confirmed, naming the pages', function (): void {
    $entry = pageUpload($this->alphaId);
    $id = useOnPage($this->alphaId, $entry);

    expect(fn (): ActionResult => lynx()->run(DeleteMedia::class, ['id' => $id]))->toThrow(ValidationException::class, '/courses/alpha');

    lynx()->run(DeleteMedia::class, ['id' => $id, 'confirm_used' => true]);

    expect(DB::table(MediaTables::MEDIA)->find($id))->toBeNull()
        ->and(DB::table(MediaTables::USAGES)->count())->toBe(0)
        ->and(Storage::disk('public')->exists('lynx/'.$entry['file']))->toBeFalse();
});

it('refuses a file used on a page the user cannot view, even confirmed', function (): void {
    // Beta's file, which the console also saved on Alpha.
    $entry = pageUpload($this->betaId);
    $id = useOnPage($this->betaId, $entry);
    useOnPage($this->alphaId, $entry);
    $editor = mediaActor(5, ['media.view' => [], 'media.delete' => [], 'pages.view' => ['branches' => [$this->betaId]]]);

    expect(fn (): mixed => lynx()->actingAs($editor, fn (): ActionResult => lynx()->run(DeleteMedia::class, ['id' => $id, 'confirm_used' => true])))
        ->toThrow(ValidationException::class)
        ->and(DB::table(MediaTables::MEDIA)->find($id))->not->toBeNull();
});

it('hides a page file from users who cannot view its page', function (): void {
    $pageFile = useOnPage($this->alphaId, pageUpload($this->alphaId));
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => []]]);
    $editor = mediaActor(6, ['media.view' => [], 'media.delete' => [], 'pages.view' => ['branches' => [$this->betaId]]]);

    expect(fn (): mixed => lynx()->actingAs($editor, fn (): ActionResult => lynx()->run(DeleteMedia::class, ['id' => $pageFile])))->toThrow(ValidationException::class);
});

it('needs media.delete', function (): void {
    $viewer = mediaActor(7, ['media.view' => []]);

    expect(fn (): mixed => lynx()->actingAs($viewer, fn (): ActionResult => lynx()->run(DeleteMedia::class, ['id' => $this->file['id']])))->toThrow(AuthorizationException::class);
});

it('keeps the file on a dry run and when the delete rolls back', function (): void {
    lynx()->run(DeleteMedia::class, ['id' => $this->file['id']], dryRun: true);
    lynx()->hook(DeleteMedia::class)->after(fn (): never => throw new ActionHalted('No.'));

    expect(fn (): ActionResult => lynx()->run(DeleteMedia::class, ['id' => $this->file['id']]))->toThrow(ActionHalted::class)
        ->and(DB::table(MediaTables::MEDIA)->find($this->file['id']))->not->toBeNull()
        ->and(Storage::disk('public')->exists('lynx/'.$this->file['file']))->toBeTrue();
});
