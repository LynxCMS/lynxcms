<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use LynxCms\Contracts\Actions\Actor;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Permissions\Role;
use LynxCms\Media\Actions\SaveMediaFolder;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Actions\UpdateMedia;
use LynxCms\Media\Library\LibraryFilter;
use LynxCms\Media\Library\LibraryQuery;
use LynxCms\Media\MediaTables;

/**
 * The library screen's list (ADR-0161, ADR-0163): folder, search, type and Unused filters, and
 * only the files the user may see.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['max_files' => 3]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta');
    $this->alphaId = (int) $alpha->id;
    $this->betaId = (int) $beta->id;
});

/** Stores a library file; returns its id. */
function queryLibraryFile(string $filename, string $contents = '', ?int $folder = null): int
{
    $contents = $contents === '' ? jpeg(20, 20) : $contents;

    return (int) lynx()->run(StoreMedia::class, ['base64' => base64_encode($contents), 'filename' => $filename, 'folder' => $folder])->value['id'];
}

/** Uploads a file for a page and saves it there; returns its row id. */
function libraryPageFile(int $pageId, string $filename): int
{
    $entry = lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(20, 20)), 'filename' => $filename])->value;
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => ['gallery' => [['values' => $entry]]]]);

    return (int) DB::table(MediaTables::MEDIA)->where('path', $entry['file'])->value('id');
}

/** @return list<int> the ids the filter lists, newest first */
function libraryListed(LibraryFilter $filter, ?Actor $actor = null): array
{
    return array_map(intval(...), app(LibraryQuery::class)->query($actor ?? Actor::cli(), $filter)->pluck('id')->all());
}

it('lists a folder\'s files, newest first, and the Main library\'s at the top level', function (): void {
    $press = (int) lynx()->run(SaveMediaFolder::class, ['name' => 'Press'])->value['id'];
    $logo = queryLibraryFile('logo.jpg', folder: $press);
    $old = queryLibraryFile('old.jpg');
    $new = queryLibraryFile('new.jpg');

    expect(libraryListed(new LibraryFilter))->toBe([$new, $old])
        ->and(libraryListed(new LibraryFilter(folder: $press)))->toBe([$logo]);
});

it('searches names, alt text, descriptions and tags in every folder', function (): void {
    $press = (int) lynx()->run(SaveMediaFolder::class, ['name' => 'Press'])->value['id'];
    $harbor = queryLibraryFile('Harbor.jpg', folder: $press);
    $tagged = queryLibraryFile('a.jpg');
    $described = queryLibraryFile('b.jpg');
    queryLibraryFile('other.jpg');
    lynx()->run(UpdateMedia::class, ['id' => $tagged, 'tags' => ['harbors']]);
    lynx()->run(UpdateMedia::class, ['id' => $described, 'alt' => ['pt' => 'Um HARBOR antigo']]);

    expect(libraryListed(new LibraryFilter(search: 'harbor')))->toEqualCanonicalizing([$harbor, $tagged, $described]);
});

it('filters by type', function (): void {
    $image = queryLibraryFile('a.jpg');
    $document = queryLibraryFile('brochure.pdf', '%PDF-1.4 brochure');

    expect(libraryListed(new LibraryFilter(type: 'images')))->toBe([$image])
        ->and(libraryListed(new LibraryFilter(type: 'documents')))->toBe([$document]);
});

it('lists files no page uses under Unused', function (): void {
    $used = libraryPageFile($this->alphaId, 'used.jpg');
    $unused = queryLibraryFile('unused.jpg');

    expect(libraryListed(new LibraryFilter(isUnused: true)))->toBe([$unused])
        ->and(libraryListed(new LibraryFilter))->toEqualCanonicalizing([$used, $unused]);
});

it('lists images without alt text under Missing alt text', function (): void {
    $described = queryLibraryFile('described.jpg');
    $bare = queryLibraryFile('bare.jpg');
    $decorative = queryLibraryFile('decorative.jpg');
    queryLibraryFile('brochure.pdf', '%PDF-1.4 brochure');
    lynx()->run(UpdateMedia::class, ['id' => $described, 'alt' => ['pt' => 'Um porto']]);
    lynx()->run(UpdateMedia::class, ['id' => $decorative, 'decorative' => true]);
    $upload = fn (string $name): array => lynx()->run(StoreMedia::class, ['page' => $this->alphaId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(20, 20)), 'filename' => $name])->value;
    [$pageBare, $pageDescribed, $pageDecorative] = [$upload('bare-page.jpg'), $upload('described-page.jpg'), $upload('decorative-page.jpg')];
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [
        ['values' => $pageBare],
        ['values' => $pageDescribed + ['alt' => ['default' => 'A still']]],
        ['values' => $pageDecorative + ['decorative' => true]],
    ]]]);
    $pageBareId = (int) DB::table(MediaTables::MEDIA)->where('path', $pageBare['file'])->value('id');

    expect(libraryListed(new LibraryFilter(isMissingAlt: true)))->toEqualCanonicalizing([$bare, $pageBareId]);
});

it('shows a page\'s files only to users who may view the page, and library files with media.view', function (): void {
    $alpha = libraryPageFile($this->alphaId, 'alpha.jpg');
    $beta = libraryPageFile($this->betaId, 'beta.jpg');
    $library = queryLibraryFile('shared.jpg');
    Role::query()->where('name', 'superuser')->firstOrFail()->assign(99);
    $role = Role::query()->create(['name' => 'beta-editor', 'label' => 'Beta']);
    $role->grants()->create(['permission' => 'media.view']);
    $role->grants()->create(['permission' => 'pages.view', 'branches' => [$this->betaId]]);
    $role->assign(5);
    $blind = Role::query()->create(['name' => 'blind', 'label' => 'Blind']);
    $blind->grants()->create(['permission' => 'pages.view']);
    $blind->assign(6);

    expect(libraryListed(new LibraryFilter, Actor::user(5)))->toEqualCanonicalizing([$beta, $library])
        ->and(libraryListed(new LibraryFilter, Actor::user(6)))->toEqualCanonicalizing([$alpha, $beta]);
});

it('indexes usages by file and page for the Missing alt text filter', function (): void {
    $indexes = array_column(Schema::getIndexes(MediaTables::USAGES), 'columns');

    expect($indexes)->toContain(['media_id', 'page_id'])->not->toContain(['media_id']);
});
