<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LynxCms\Contracts\Actions\Actor;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Roles\AssignRoles;
use LynxCms\Core\Actions\Roles\SaveRole;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Core\Actions\Runner\ActionRunner;
use LynxCms\Media\Actions\PruneMedia;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Fields\VideosType;
use LynxCms\Media\MediaPaths;
use LynxCms\Media\MediaTables;
use LynxCms\Media\Values\Pageimage;
use LynxCms\Media\Values\Pagevideo;

/**
 * The videos field type (ADR-0167): video files with a poster from the library and captions per
 * language, read by templates as Pagevideo.
 */
beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    courseSite();
    lynx()->fields->add('clips', 'videos');
    lynx()->fields->add('downloads', 'files');
    lynx()->fields->add('lectures', 'videos', settings: ['private' => true]);
    lynx()->templates->update('course', ['add' => ['clips', 'downloads', 'lectures']]);
    $this->pageId = (int) createCourses('alpha')['alpha']->id;
    $this->poster = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(640, 360)), 'filename' => 'still.jpg'])->value;
    lynx()->run(SaveRole::class, ['name' => 'editor', 'grants' => [['permission' => 'pages.view'], ['permission' => 'pages.edit'], ['permission' => 'media.view']]]);
    lynx()->run(AssignRoles::class, ['user' => '5', 'roles' => ['editor']]);
});

/** Captions in WebVTT. */
function webVtt(string $line = 'Hello'): string
{
    return "WEBVTT\n\n00:00.000 --> 00:02.000\n{$line}\n";
}

/** Stores a file for the page's field; returns the entry's values. */
function storeFor(int $pageId, string $field, string $contents, string $filename): array
{
    return lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => $field, 'base64' => base64_encode($contents), 'filename' => $filename])->value;
}

/** A video entry with its poster and captions, saved on the page by an editor, whose values are checked. */
function savedVideo(int $pageId, array $extra = [], string $field = 'clips'): array
{
    $values = storeFor($pageId, $field, mp4Video(), 'intro.mp4') + $extra;
    app(ActionRunner::class)->actingAs(Actor::user(5), fn (): ActionResult => lynx()->run(SavePage::class, ['id' => $pageId, 'values' => [$field => [['values' => $values]]]]));

    return $values;
}

it('stores captions for a videos field, and refuses them elsewhere or without WebVTT content', function (): void {
    $captions = storeFor($this->pageId, 'clips', webVtt(), 'Subtitles EN.vtt');

    expect($captions['file'])->toMatch('#^'.$this->pageId.'/subtitles-en-[a-z0-9]{16}\.vtt$#')
        ->and($captions['mime'])->toBe('text/vtt')
        ->and(fn (): array => storeFor($this->pageId, 'clips', 'Not captions', 'fake.vtt'))->toThrow(ValidationException::class)
        ->and(fn (): array => storeFor($this->pageId, 'downloads', webVtt(), 'subs.vtt'))->toThrow(ValidationException::class);
});

it('refuses captions as a video of the field', function (): void {
    $captions = storeFor($this->pageId, 'clips', webVtt(), 'subs.vtt');

    expect(fn () => app(ActionRunner::class)->actingAs(Actor::user(5), fn (): ActionResult => lynx()->run(SavePage::class, ['id' => $this->pageId, 'values' => ['clips' => [['values' => $captions]]]])))->toThrow(ValidationException::class);
});

it('reads a video with its poster and captions in templates', function (): void {
    $captions = storeFor($this->pageId, 'clips', webVtt(), 'subs.vtt');
    savedVideo($this->pageId, ['poster' => $this->poster['file'], 'captions' => ['default' => $captions['file']]]);

    $video = lynx()->pages->get((string) $this->pageId)->clips->first();

    expect($video)->toBeInstanceOf(Pagevideo::class)
        ->and($video->poster())->toBeInstanceOf(Pageimage::class)
        ->and($video->poster()->width())->toBe(640)
        ->and(array_keys($video->captions()))->toBe(['default'])
        ->and($video->captions()['default']->url())->toEndWith(basename($captions['file']));
});

it('reads no poster and no captions for a plain video', function (): void {
    savedVideo($this->pageId);

    $video = lynx()->pages->get((string) $this->pageId)->clips->first();

    expect($video->poster())->toBeNull()->and($video->captions())->toBe([]);
});

it('refuses a poster that is not a library image, and captions that are not WebVTT or for no language', function (array $extra): void {
    expect(fn (): array => savedVideo($this->pageId, $extra))->toThrow(ValidationException::class);
})->with([
    'a video as poster' => fn (): array => ['poster' => lynx()->run(StoreMedia::class, ['base64' => base64_encode(mp4Video()), 'filename' => 'clip.mp4'])->value['file']],
    'a missing poster' => fn (): array => ['poster' => 'library/999/none-aaaaaaaaaaaaaaaa.jpg'],
    'the page\'s video as poster' => fn (): array => ['poster' => storeFor(test()->pageId, 'clips', mp4Video(), 'other.mp4')['file']],
    'another page\'s frame as poster' => fn (): array => ['poster' => storeFor((int) createCourses('beta')['beta']->id, 'clips', jpeg(320, 180), 'frame.jpg')['file']],
    'captions for an unknown language' => fn (): array => ['captions' => ['xx' => storeFor(test()->pageId, 'clips', webVtt(), 'subs.vtt')['file']]],
    'a video as captions' => fn (): array => ['captions' => ['default' => storeFor(test()->pageId, 'clips', mp4Video(), 'other.mp4')['file']]],
]);

it('records the poster as used by the page', function (): void {
    savedVideo($this->pageId, ['poster' => $this->poster['file']]);

    expect(DB::table(MediaTables::USAGES)->where('media_id', $this->poster['id'])->where('page_id', $this->pageId)->exists())->toBeTrue();
});

it('keeps saved captions when unused files are pruned', function (): void {
    $captions = storeFor($this->pageId, 'clips', webVtt(), 'subs.vtt');
    $stray = storeFor($this->pageId, 'clips', webVtt('Stray'), 'stray.vtt');
    savedVideo($this->pageId, ['captions' => ['default' => $captions['file']]]);
    $paths = app(MediaPaths::class);

    lynx()->run(PruneMedia::class, ['older_than_hours' => 0]);

    expect(Storage::disk('public')->exists($paths->path($captions['file'])))->toBeTrue()
        ->and(Storage::disk('public')->exists($paths->path($stray['file'])))->toBeFalse();
});

it('serves the captions of a private field\'s video to visitors of a published page', function (): void {
    $captions = storeFor($this->pageId, 'lectures', webVtt(), 'subs.vtt');
    savedVideo($this->pageId, ['captions' => ['default' => $captions['file']]], 'lectures');
    $url = lynx()->pages->get((string) $this->pageId)->lectures->first()->captions()['default']->url();

    $this->get($url)->assertOk();
});

it('takes a frame stored for the page as poster, with its size', function (): void {
    $frame = storeFor($this->pageId, 'clips', jpeg(480, 270), 'intro-poster.jpg');
    savedVideo($this->pageId, ['poster' => $frame['file']]);
    $poster = lynx()->pages->get((string) $this->pageId)->clips->first()->poster();

    expect($frame['file'])->toStartWith($this->pageId.'/')
        ->and($poster)->toBeInstanceOf(Pageimage::class)
        ->and($poster->file())->toBe($frame['file'])
        ->and([$poster->width(), $poster->height()])->toBe([480, 270]);
});

it('takes a library image stored in a page\'s folder as a library poster, not a frame', function (): void {
    // A page's image joins the library, keeping its path, when another page uses it (ADR-0166).
    lynx()->fields->add('stills', 'images');
    lynx()->templates->update('course', ['add' => ['stills']]);
    $betaId = (int) createCourses('beta')['beta']->id;
    $image = storeFor($betaId, 'stills', jpeg(640, 360), 'cover.jpg');
    lynx()->run(SavePage::class, ['id' => $betaId, 'values' => ['stills' => [['values' => $image]]]]);
    lynx()->run(SavePage::class, ['id' => $this->pageId, 'values' => ['stills' => [['values' => $image]]]]);

    savedVideo($this->pageId, ['poster' => $image['file']]);
    $video = lynx()->pages->get((string) $this->pageId)->clips->first();

    expect($image['file'])->toStartWith($betaId.'/')
        ->and([$video->poster()->width(), $video->poster()->height()])->toBe([640, 360])
        ->and(app(VideosType::class)->relatedFiles($video->stored()))->toBe([]);
});

it('keeps a saved frame poster when unused files are pruned', function (): void {
    $frame = storeFor($this->pageId, 'clips', jpeg(480, 270), 'intro-poster.jpg');
    savedVideo($this->pageId, ['poster' => $frame['file']]);

    lynx()->run(PruneMedia::class, ['older_than_hours' => 0]);

    expect(Storage::disk('public')->exists(app(MediaPaths::class)->path($frame['file'])))->toBeTrue();
});

it('serves the frame poster of a private field\'s video to visitors of a published page', function (): void {
    $frame = storeFor($this->pageId, 'lectures', jpeg(480, 270), 'intro-poster.jpg');
    savedVideo($this->pageId, ['poster' => $frame['file']], 'lectures');
    $url = lynx()->pages->get((string) $this->pageId)->lectures->first()->poster()->url();

    $this->get($url)->assertOk();
});

it('refuses a frame as a video of the field', function (): void {
    $frame = storeFor($this->pageId, 'clips', jpeg(480, 270), 'intro-poster.jpg');

    expect(fn (): mixed => app(ActionRunner::class)->actingAs(Actor::user(5), fn (): ActionResult => lynx()->run(SavePage::class, ['id' => $this->pageId, 'values' => ['clips' => [['values' => $frame]]]])))
        ->toThrow(ValidationException::class);
});
