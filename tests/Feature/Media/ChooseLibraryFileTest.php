<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LynxCms\Contracts\Actions\Actor;
use LynxCms\Core\Actions\Pages\DuplicatePage;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Roles\AssignRoles;
use LynxCms\Core\Actions\Roles\SaveRole;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Core\Actions\Runner\ActionRunner;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\MediaTables;

/**
 * A page's value may name a library file, or another page's file, that the editor may see
 * (ADR-0163, ADR-0165): pages.save checks it against its row instead of the page's own folder.
 */
beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    courseSite();
    lynx()->fields->add('gallery', 'images');
    lynx()->fields->add('downloads', 'files', settings: ['extensions' => 'pdf']);
    lynx()->fields->add('slides', 'images', settings: ['private' => true]);
    lynx()->templates->update('course', ['add' => ['gallery', 'downloads', 'slides']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta');
    $this->alphaId = (int) $alpha->id;
    $this->betaId = (int) $beta->id;
    $this->library = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(400, 300)), 'filename' => 'harbor.jpg'])->value;
});

/** Gives user 5 a role with these grants. */
function chooserRole(array $grants): void
{
    lynx()->run(SaveRole::class, ['name' => 'chooser', 'grants' => $grants]);
    lynx()->run(AssignRoles::class, ['user' => '5', 'roles' => ['chooser']]);
}

/** @param  array<string, mixed>  $entry */
function saveChosen(int $page, string $field, array $entry): mixed
{
    return app(ActionRunner::class)->actingAs(Actor::user(5), fn (): ActionResult => lynx()->run(SavePage::class, ['id' => $page, 'values' => [$field => [['values' => $entry]]]]));
}

/** @return array<string, mixed> the first stored entry of the field */
function chosenEntry(int $page, string $field): array
{
    return array_first(lynx()->pages->get($page)->rawValuesOf($field))[0]['values'];
}

it('saves a library file an editor may see, with the facts its row holds', function (): void {
    chooserRole([['permission' => 'pages.view'], ['permission' => 'pages.edit'], ['permission' => 'media.view']]);

    saveChosen($this->alphaId, 'gallery', ['file' => $this->library['file'], 'bytes' => 1, 'mime' => 'image/gif', 'width' => 9000, 'height' => 9000]);

    expect(chosenEntry($this->alphaId, 'gallery'))->toMatchArray(['file' => $this->library['file'], 'bytes' => $this->library['bytes'], 'mime' => 'image/jpeg', 'width' => 400, 'height' => 300]);
});

it('refuses a library file without media.view', function (): void {
    chooserRole([['permission' => 'pages.view'], ['permission' => 'pages.edit']]);

    saveChosen($this->alphaId, 'gallery', $this->library);
})->throws(ValidationException::class);

it('saves another page\'s file the editor may view', function (): void {
    chooserRole([['permission' => 'pages.view'], ['permission' => 'pages.edit']]);
    $entry = lynx()->run(StoreMedia::class, ['page' => $this->betaId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(40, 30)), 'filename' => 'still.jpg'])->value;
    lynx()->run(SavePage::class, ['id' => $this->betaId, 'values' => ['gallery' => [['values' => $entry]]]]);

    saveChosen($this->alphaId, 'gallery', $entry);

    expect(chosenEntry($this->alphaId, 'gallery')['file'])->toBe($entry['file']);
});

it('refuses another page\'s file outside the editor\'s branch', function (): void {
    chooserRole([['permission' => 'pages.view', 'branches' => [$this->alphaId]], ['permission' => 'pages.edit', 'branches' => [$this->alphaId]]]);
    $entry = lynx()->run(StoreMedia::class, ['page' => $this->betaId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(40, 30)), 'filename' => 'still.jpg'])->value;
    lynx()->run(SavePage::class, ['id' => $this->betaId, 'values' => ['gallery' => [['values' => $entry]]]]);

    saveChosen($this->alphaId, 'gallery', $entry);
})->throws(ValidationException::class);

it('refuses a library file of a type the field does not allow', function (): void {
    chooserRole([['permission' => 'pages.view'], ['permission' => 'pages.edit'], ['permission' => 'media.view']]);

    saveChosen($this->alphaId, 'downloads', $this->library);
})->throws(ValidationException::class);

it('refuses a library file in a private field', function (): void {
    chooserRole([['permission' => 'pages.view'], ['permission' => 'pages.edit'], ['permission' => 'media.view']]);

    saveChosen($this->alphaId, 'slides', $this->library);
})->throws(ValidationException::class);

it('keeps a library file the page holds after the editor loses media.view', function (): void {
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $this->library]]]]);
    chooserRole([['permission' => 'pages.view'], ['permission' => 'pages.edit']]);

    saveChosen($this->alphaId, 'gallery', chosenEntry($this->alphaId, 'gallery'));

    expect(chosenEntry($this->alphaId, 'gallery')['file'])->toBe($this->library['file'])
        ->and(DB::table(MediaTables::USAGES)->where('page_id', $this->alphaId)->count())->toBe(1);
});

it('keeps a library file shared when the page is duplicated', function (): void {
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $this->library]]]]);

    $copy = lynx()->run(DuplicatePage::class, ['page' => (string) $this->alphaId])->value;

    expect(chosenEntry((int) $copy->id, 'gallery')['file'])->toBe($this->library['file'])
        ->and(Storage::disk('public')->allFiles('lynx/'.$copy->id))->toBe([]);
});
