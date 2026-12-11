<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LynxCms\Contracts\Actions\ActionHalted;
use LynxCms\Contracts\Actions\Actor;
use LynxCms\Core\Permissions\Role;
use LynxCms\Media\Actions\SaveMediaFolder;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\MediaTables;

/**
 * Uploads to the media library (ADR-0161): media.store without a page.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
});

/** @param  array<string, mixed>  $input */
function uploadToLibrary(array $input = []): mixed
{
    return lynx()->run(StoreMedia::class, $input + ['base64' => base64_encode(jpeg(500, 400)), 'filename' => 'Harbor at Dawn.jpg'])->value;
}

/** @param  list<string>  $permissions */
function libraryUser(int $id, array $permissions): Actor
{
    Role::query()->where('name', 'superuser')->firstOrFail()->assign(99);
    $role = Role::query()->create(['name' => "library-{$id}", 'label' => "Library {$id}"]);

    foreach ($permissions as $permission) {
        $role->grants()->create(['permission' => $permission]);
    }

    $role->assign($id);

    return Actor::user($id);
}

it('stores a library file in its own folder with a row', function (): void {
    $stored = uploadToLibrary();
    $row = DB::table(MediaTables::MEDIA)->find($stored['id']);

    expect($stored['file'])->toMatch("#^library/{$stored['id']}/harbor-at-dawn-[a-z0-9]{16}\.jpg$#")
        ->and(Storage::disk('public')->exists('lynx/'.$stored['file']))->toBeTrue()
        ->and($row)->toMatchObject(['path' => $stored['file'], 'name' => 'Harbor at Dawn.jpg', 'mime' => 'image/jpeg', 'width' => 500, 'height' => 400, 'home_page_id' => null, 'folder_id' => null]);
});

it('takes an audio file under the library\'s own types', function (): void {
    $stored = uploadToLibrary(['base64' => base64_encode(mp3Audio()), 'filename' => 'interview.mp3']);

    expect($stored['file'])->toMatch('#/interview-[a-z0-9]{16}\.mp3$#')
        ->and(DB::table(MediaTables::MEDIA)->find($stored['id'])?->mime)->toStartWith('audio/');
});

it('puts the file in a folder', function (): void {
    $folder = lynx()->run(SaveMediaFolder::class, ['name' => 'Press'])->value;

    expect(DB::table(MediaTables::MEDIA)->find(uploadToLibrary(['folder' => $folder['id']])['id'])?->folder_id)->toBe($folder['id']);
});

it('refuses a folder that does not exist and a type no field takes', function (): void {
    expect(fn (): mixed => uploadToLibrary(['folder' => 999]))->toThrow(ValidationException::class)
        ->and(fn (): mixed => uploadToLibrary(['base64' => base64_encode('<?php echo 1;'), 'filename' => 'shell.php']))->toThrow(ValidationException::class)
        ->and(DB::table(MediaTables::MEDIA)->count())->toBe(0);
});

it('lets media.upload store without pages.edit, and refuses everyone else', function (): void {
    $uploader = libraryUser(5, ['media.view', 'media.upload']);
    $viewer = libraryUser(6, ['media.view']);

    expect(lynx()->actingAs($uploader, fn (): mixed => uploadToLibrary()))->toHaveKey('id')
        ->and(fn (): mixed => lynx()->actingAs($viewer, fn (): mixed => uploadToLibrary()))->toThrow(AuthorizationException::class);
});

it('writes nothing on a dry run', function (): void {
    lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(10, 10)), 'filename' => 'a.jpg'], dryRun: true);

    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(DB::table(MediaTables::MEDIA)->count())->toBe(0);
});

it('removes the file and the row when the action rolls back', function (): void {
    lynx()->hook(StoreMedia::class)->after(fn (): never => throw new ActionHalted('No.'));

    expect(fn (): mixed => uploadToLibrary())->toThrow(ActionHalted::class)
        ->and(Storage::disk('public')->allFiles())->toBe([])
        ->and(DB::table(MediaTables::MEDIA)->count())->toBe(0);
});
