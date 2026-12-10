<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Roles\AssignRoles;
use LynxCms\Core\Actions\Roles\SaveRole;
use LynxCms\Core\Pages\Page;
use LynxCms\Finder\Catalog\ConditionCatalog;
use LynxCms\Finder\Catalog\Kind;
use LynxCms\Finder\Catalog\Subject;
use LynxCms\Finder\Search\FinderQuery;
use LynxCms\Finder\SelectorWriter;
use LynxCms\Media\Actions\StoreMedia;

/*
 * The Finder compares a media field's files by their properties (ADR-0049): alt text, description,
 * tags, file name, type, width, height, language with per_language, and the fields the media field
 * adds. A condition matches a page when one of its files does; "is filled" when every file does.
 */

beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('caption', 'text');
    lynx()->fields->add('gallery', 'images', settings: ['fields' => [['name' => 'caption']], 'tags' => ['hero', 'news']]);
    lynx()->fields->add('downloads', 'files');
    lynx()->templates->update('course', ['add' => ['gallery', 'downloads']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta', 'gamma');
    $image = fn (Page $page, string $name, int $width): array => lynx()->run(StoreMedia::class, ['page' => $page->id, 'field' => 'gallery', 'base64' => base64_encode(jpeg($width, 300)), 'filename' => $name])->value;
    lynx()->run(SavePage::class, ['id' => $alpha->id, 'values' => ['gallery' => [
        ['values' => $image($alpha, 'harbor.jpg', 400) + ['alt' => ['default' => 'A harbor'], 'caption' => 'Dawn', 'tags' => ['hero']]],
        ['values' => $image($alpha, 'pier.jpg', 200)],
    ]]]);
    lynx()->run(SavePage::class, ['id' => $beta->id, 'values' => ['gallery' => [['values' => $image($beta, 'lake.jpg', 800) + ['alt' => ['default' => 'A lake']]]]]]);
});

/**
 * @param  array<string, string>  $condition
 * @return list<string>
 */
function mediaFound(array $condition): array
{
    $query = FinderQuery::fromArray(['groups' => [['conditions' => [$condition]]]]);
    $names = lynx()->pages->find('template=course, '.app(SelectorWriter::class)->terms($query))->map(fn (Page $page): string => $page->name());
    sort($names);

    return $names;
}

it('offers a media field\'s file properties and the fields it adds', function (): void {
    $catalog = app(ConditionCatalog::class);

    expect($catalog->find('gallery.alt')?->kind)->toBe(Kind::Text)
        ->and($catalog->find('gallery.width')?->kind)->toBe(Kind::Number)
        ->and($catalog->find('gallery.tags')?->kind)->toBe(Kind::Choice)
        ->and($catalog->find('gallery.tags')?->options)->toBe(['hero' => 'hero', 'news' => 'news'])
        ->and($catalog->find('gallery.caption')?->kind)->toBe(Kind::Text)
        ->and($catalog->find('downloads.file')?->kind)->toBe(Kind::Text)
        ->and($catalog->find('downloads.alt'))->toBeNull()
        ->and($catalog->find('gallery.language'))->toBeNull()
        ->and($catalog->find('gallery.bytes'))->toBeNull();
});

it('offers the language of each file in a field with a file per language', function (): void {
    lynx()->fields->update('gallery', ['settings' => ['per_language' => true]]);

    expect(app(ConditionCatalog::class)->find('gallery.language')?->kind)->toBe(Kind::Choice);
});

it('finds pages by their files\' properties', function (): void {
    expect(mediaFound(['subject' => 'gallery.alt', 'operator' => 'contains', 'value' => 'harbor']))->toBe(['alpha'])
        ->and(mediaFound(['subject' => 'gallery.width', 'operator' => 'gt', 'value' => '500']))->toBe(['beta'])
        ->and(mediaFound(['subject' => 'gallery.tags', 'operator' => 'is', 'value' => 'hero']))->toBe(['alpha'])
        ->and(mediaFound(['subject' => 'gallery.caption', 'operator' => 'contains', 'value' => 'dawn']))->toBe(['alpha'])
        ->and(mediaFound(['subject' => 'gallery.file', 'operator' => 'contains', 'value' => 'pier']))->toBe(['alpha']);
});

it('finds pages with a file missing a property, and pages whose every file has it', function (): void {
    expect(mediaFound(['subject' => 'gallery.alt', 'operator' => 'blank']))->toBe(['alpha'])
        ->and(mediaFound(['subject' => 'gallery.alt', 'operator' => 'filled']))->toBe(['beta']);
});

it('leaves file properties out of the result columns', function (): void {
    expect(array_map(fn (Subject $subject): string => $subject->key, app(ConditionCatalog::class)->columns()))->not->toContain('gallery.alt');
});

it('leaves out the properties of a field the role may not view', function (): void {
    lynx()->run(SaveRole::class, ['name' => 'staff', 'grants' => [['permission' => 'admin.access']]]);
    lynx()->fields->update('gallery', ['settings' => ['access' => ['view' => ['staff']]]]);
    lynx()->run(SaveRole::class, ['name' => 'writer', 'grants' => [['permission' => 'admin.access'], ['permission' => 'pages.view']]]);
    lynx()->run(AssignRoles::class, ['user' => '1', 'roles' => ['superuser']]);
    lynx()->run(AssignRoles::class, ['user' => '4', 'roles' => ['writer']]);
    $this->actingAs(new GenericUser(['id' => 4]));

    expect(app(ConditionCatalog::class)->find('gallery.alt'))->toBeNull();
});
