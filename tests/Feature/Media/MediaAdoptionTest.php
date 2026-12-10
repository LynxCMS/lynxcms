<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\MediaTables;

/**
 * Choosing a page file on another page makes it a library file (ADR-0162): its details are copied
 * from its uploading page's value to its row once, and it no longer belongs to that page.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('gallery', 'images', settings: ['tags' => ['hero', 'news']]);
    lynx()->templates->update('course', ['add' => ['gallery']]);
    ['alpha' => $alpha, 'beta' => $beta] = createCourses('alpha', 'beta');
    $this->alphaId = (int) $alpha->id;
    $this->betaId = (int) $beta->id;
    $this->entry = lynx()->run(StoreMedia::class, ['page' => $this->betaId, 'field' => 'gallery', 'base64' => base64_encode(jpeg(40, 30)), 'filename' => 'still.jpg'])->value;
    $details = ['alt' => ['default' => 'A harbor', 'pt' => 'Um porto'], 'description' => ['default' => 'At dawn'], 'tags' => ['hero'], 'focus' => ['x' => 20, 'y' => 30, 'zoom' => 0], 'decorative' => false];
    lynx()->run(SavePage::class, ['id' => $this->betaId, 'values' => ['gallery' => [['values' => $details + $this->entry]]]]);
    $this->mediaId = (int) DB::table(MediaTables::MEDIA)->where('path', $this->entry['file'])->value('id');
});

/** @return array<string, string|null> alt text by language code */
function adoptedAlts(int $mediaId): array
{
    $codes = lynx()->languages->all()->mapWithKeys(fn ($language): array => [(int) $language->id => (string) $language->code])->all();

    return DB::table(MediaTables::TEXTS)->where('media_id', $mediaId)->get()
        ->mapWithKeys(fn ($row): array => [$codes[(int) $row->language_id] => $row->alt])->all();
}

it('makes another page\'s file a library file with its details when a page uses it', function (): void {
    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $this->entry]]]]);

    $row = DB::table(MediaTables::MEDIA)->find($this->mediaId);
    expect($row->home_page_id)->toBeNull()
        ->and($row->path)->toBe($this->entry['file'])
        ->and(json_decode((string) $row->tags, true))->toBe(['hero'])
        ->and(json_decode((string) $row->focus, true))->toMatchArray(['x' => 20, 'y' => 30])
        ->and(adoptedAlts($this->mediaId))->toEqualCanonicalizing(['default' => 'A harbor', 'pt' => 'Um porto'])
        ->and(DB::table(MediaTables::TEXTS)->where('media_id', $this->mediaId)->whereNotNull('description')->value('description'))->toBe('At dawn');
});

it('leaves the uploading page\'s own value as it was', function (): void {
    $before = lynx()->pages->get($this->betaId)->rawValuesOf('gallery');

    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $this->entry]]]]);

    expect(lynx()->pages->get($this->betaId)->rawValuesOf('gallery'))->toBe($before);
});

it('keeps a file its own page uses, and its page\'s draft uses, a page file', function (): void {
    lynx()->run(SavePage::class, ['id' => $this->betaId, 'values' => ['gallery' => [['values' => $this->entry]]]]);
    lynx()->pages->saveDraft('/courses/beta/', ['gallery' => [['values' => $this->entry]]]);

    expect(DB::table(MediaTables::MEDIA)->where('id', $this->mediaId)->value('home_page_id'))->toBe($this->betaId);
});

it('makes a file a library file without details when its page no longer uses it', function (): void {
    lynx()->run(SavePage::class, ['id' => $this->betaId, 'values' => ['gallery' => []]]);

    lynx()->run(SavePage::class, ['id' => $this->alphaId, 'values' => ['gallery' => [['values' => $this->entry]]]]);

    expect(DB::table(MediaTables::MEDIA)->where('id', $this->mediaId)->value('home_page_id'))->toBeNull()
        ->and(adoptedAlts($this->mediaId))->toBe([]);
});
