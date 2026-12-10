<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LynxCms\Contracts\Actions\ActionHalted;
use LynxCms\Contracts\Actions\Actor;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Core\Permissions\Role;
use LynxCms\Media\Actions\DeleteMediaFolder;
use LynxCms\Media\Actions\SaveMediaFolder;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\MediaTables;

/**
 * Library folders (ADR-0161): media.folders.save and media.folders.delete.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
});

/** @param  array<string, mixed>  $input */
function saveFolder(array $input): int
{
    return (int) lynx()->run(SaveMediaFolder::class, $input)->value['id'];
}

it('creates nested folders and renames and moves one', function (): void {
    $press = saveFolder(['name' => 'Press']);
    $kits = saveFolder(['name' => 'Kits', 'parent' => $press]);
    $logos = saveFolder(['name' => 'Logos']);

    saveFolder(['id' => $kits, 'name' => 'Press kits', 'parent' => $logos]);

    expect(DB::table(MediaTables::FOLDERS)->find($kits))->toMatchObject(['name' => 'Press kits', 'parent_id' => $logos]);
});

it('refuses a second folder of the same name beside the first', function (): void {
    saveFolder(['name' => 'Press']);

    expect(fn (): int => saveFolder(['name' => 'press']))->toThrow(ValidationException::class);
});

it('refuses to put a folder inside itself or one of its folders', function (): void {
    $press = saveFolder(['name' => 'Press']);
    $kits = saveFolder(['name' => 'Kits', 'parent' => $press]);

    expect(fn (): int => saveFolder(['id' => $press, 'name' => 'Press', 'parent' => $kits]))->toThrow(ValidationException::class)
        ->and(fn (): int => saveFolder(['id' => $press, 'name' => 'Press', 'parent' => $press]))->toThrow(ValidationException::class);
});

it('deletes an empty folder and refuses one with files or folders', function (): void {
    $press = saveFolder(['name' => 'Press']);
    $kits = saveFolder(['name' => 'Kits', 'parent' => $press]);
    $logos = saveFolder(['name' => 'Logos']);
    lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(10, 10)), 'filename' => 'logo.jpg', 'folder' => $logos]);

    lynx()->run(DeleteMediaFolder::class, ['id' => $kits]);

    expect(DB::table(MediaTables::FOLDERS)->find($kits))->toBeNull()
        ->and(fn (): ActionResult => lynx()->run(DeleteMediaFolder::class, ['id' => $logos]))->toThrow(ValidationException::class)
        ->and(fn (): ActionResult => lynx()->run(DeleteMediaFolder::class, ['id' => 999]))->toThrow(ValidationException::class);

    saveFolder(['name' => 'Kits', 'parent' => $press]);
    expect(fn (): ActionResult => lynx()->run(DeleteMediaFolder::class, ['id' => $press]))->toThrow(ValidationException::class);
});

it('needs media.manage', function (): void {
    Role::query()->where('name', 'superuser')->firstOrFail()->assign(99);
    $role = Role::query()->create(['name' => 'viewer', 'label' => 'Viewer']);
    $role->grants()->create(['permission' => 'media.view']);
    $role->assign(7);

    expect(fn (): mixed => lynx()->actingAs(Actor::user(7), fn (): int => saveFolder(['name' => 'Press'])))->toThrow(AuthorizationException::class);
});

it('writes nothing on a dry run or a rollback', function (): void {
    lynx()->run(SaveMediaFolder::class, ['name' => 'Press'], dryRun: true);
    lynx()->hook(SaveMediaFolder::class)->after(fn (): never => throw new ActionHalted('No.'));

    expect(fn (): int => saveFolder(['name' => 'Logos']))->toThrow(ActionHalted::class)
        ->and(DB::table(MediaTables::FOLDERS)->count())->toBe(0);
});
