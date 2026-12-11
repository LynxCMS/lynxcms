<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Values\Pagevideo;

/**
 * <x-lynx-video> (ADR-0167): a <video> with its poster, its source and a captions track per
 * language, the current language's on by default.
 */
beforeEach(function (): void {
    Storage::fake('public');
    courseSite();
    lynx()->fields->add('clips', 'videos');
    lynx()->templates->update('course', ['add' => ['clips']]);
    $this->pageId = (int) createCourses('alpha')['alpha']->id;
});

/** A saved video with these extra values; returns it as templates read it. */
function componentVideo(int $pageId, array $extra = []): Pagevideo
{
    $values = lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => 'clips', 'base64' => base64_encode(mp4Video()), 'filename' => 'intro.mp4'])->value + $extra;
    lynx()->run(SavePage::class, ['id' => $pageId, 'values' => ['clips' => [['values' => $values]]]]);

    return lynx()->pages->get((string) $pageId)->clips->first();
}

/** WebVTT captions stored for the page's clips field; returns the stored file. */
function componentCaptions(int $pageId): string
{
    return lynx()->run(StoreMedia::class, ['page' => $pageId, 'field' => 'clips', 'base64' => base64_encode("WEBVTT\n"), 'filename' => 'subs.vtt'])->value['file'];
}

function renderVideo(Pagevideo $video, string $attributes = ''): string
{
    return Blade::render('<x-lynx-video :video="$video" '.$attributes.' />', ['video' => $video]);
}

it('shows the video with its source, controls and metadata preload', function (): void {
    $html = renderVideo(componentVideo($this->pageId));

    expect($html)->toContain('<video')->toContain(' controls')->toContain('preload="metadata"')->toContain('playsinline')
        ->toContain('type="video/mp4"')->not->toContain('<track')->not->toContain('poster=')
        ->toContain('.mp4#t=0.1"');
});

it('adds the poster and a captions track per language, the current language\'s by default', function (): void {
    $poster = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(640, 360)), 'filename' => 'still.jpg'])->value['file'];
    $video = componentVideo($this->pageId, ['poster' => $poster, 'captions' => ['default' => componentCaptions($this->pageId), 'pt' => componentCaptions($this->pageId)]]);

    $html = renderVideo($video);

    expect($html)->toContain('poster="')->not->toContain('#t=0.1')
        ->and(substr_count($html, '<track kind="captions"'))->toBe(2)
        ->and($html)->toMatch('/<track kind="captions"[^>]*srclang="en"[^>]*default/')
        ->and($html)->toMatch('/<track kind="captions"[^>]*srclang="pt-PT"(?![^>]*default)/');
});

it('turns captions on for the language being shown', function (): void {
    $video = componentVideo($this->pageId, ['captions' => ['default' => componentCaptions($this->pageId), 'pt' => componentCaptions($this->pageId)]]);

    $html = lynx()->language('pt', fn (): string => renderVideo($video));

    expect($html)->toMatch('/<track kind="captions"[^>]*srclang="pt-PT"[^>]*default/');
});

it('mutes a video that plays by itself', function (): void {
    $html = renderVideo(componentVideo($this->pageId), 'autoplay loop');

    expect($html)->toContain(' autoplay')->toContain(' muted')->toContain(' loop');
});

it('renders nothing without a video', function (): void {
    expect(trim(Blade::render('<x-lynx-video :video="null" />')))->toBe('');
});
