<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use LynxCms\Contracts\Pages\PageCache;
use LynxCms\Media\Actions\PruneMedia;
use LynxCms\Media\Actions\StoreMedia;
use LynxCms\Media\Embeds\EmbedThumbnails;
use LynxCms\Media\Embeds\FetchEmbedThumbnail;
use LynxCms\Media\Embeds\VideoEmbed;
use LynxCms\Media\MediaPaths;
use LynxCms\Media\Values\Pageimage;

/*
 * <x-lynx-embed> (ADR-0168): a video from another site as its player, or as a picture with a play
 * button that opens the player in a dialog.
 */
beforeEach(function (): void {
    Storage::fake('public');
    Queue::fake();
});

function renderEmbed(string $attributes, array $data = []): string
{
    return Blade::render("<x-lynx-embed {$attributes} />", $data);
}

it('prints the player for a video address', function (): void {
    $html = renderEmbed('url="https://vimeo.com/76979871"');

    expect($html)->toContain('<iframe')->toContain('src="https://player.vimeo.com/video/76979871?dnt=1"')
        ->toContain('loading="lazy"')->toContain('allowfullscreen')->not->toContain('<dialog');
});

it('prints nothing for an address that is no known video', function (?string $url): void {
    expect(trim(renderEmbed(':url="$url"', ['url' => $url])))->toBe('');
})->with([['https://example.com/clip'], [null], ['https://x.com/n8n_io/status/2131359055113584799']]);

it('shows the template\'s image with a play button that opens the player in a dialog', function (): void {
    $cover = lynx()->run(StoreMedia::class, ['base64' => base64_encode(jpeg(1600, 900)), 'filename' => 'cover.jpg'])->value;
    $image = new Pageimage('cover', $cover);

    $html = renderEmbed('url="https://youtu.be/iGgug8_Tn1M" :image="$image" :width="800" sizes="100vw"', ['image' => $image]);

    expect($html)->toContain('<dialog')->toContain('data-lynx-embed-open')
        ->toContain('data-player="https://www.youtube-nocookie.com/embed/iGgug8_Tn1M?autoplay=1"')
        ->toContain('srcset=')->toContain('sizes="100vw"')
        ->not->toContain('<iframe');
    Queue::assertNothingPushed();
});

it('queues the video\'s thumbnail and keeps the page out of the cache until it is stored', function (): void {
    $html = renderEmbed('url="https://youtu.be/iGgug8_Tn1M" as-image');

    expect($html)->toContain('data-lynx-embed-open')->not->toContain('<img')
        ->and(request()->attributes->get(PageCache::SKIP))->toBeTrue();
    Queue::assertPushed(FetchEmbedThumbnail::class, fn (FetchEmbedThumbnail $job): bool => $job->address === 'https://youtu.be/iGgug8_Tn1M');
});

it('shows the stored thumbnail at the size asked for', function (): void {
    Storage::disk('public')->put(app(MediaPaths::class)->path('embeds/youtube-iGgug8_Tn1M.jpg'), jpeg(1280, 720));

    $html = renderEmbed('url="https://youtu.be/iGgug8_Tn1M" as-image :width="640"');

    expect($html)->toContain('<img')->toContain('embeds/youtube-iGgug8_Tn1M')->toContain('width="640"')
        ->and(request()->attributes->get(PageCache::SKIP))->toBeNull();
    Queue::assertNothingPushed();
});

it('prints the dialog script once per page', function (): void {
    $html = Blade::render('<x-lynx-embed url="https://youtu.be/iGgug8_Tn1M" as-image /><x-lynx-embed url="https://vimeo.com/76979871" as-image />');

    expect(substr_count($html, '<script'))->toBe(1);
});

it('remembers a failed thumbnail for a day', function (): void {
    app(EmbedThumbnails::class)->failed(VideoEmbed::parse('https://youtu.be/iGgug8_Tn1M'));

    renderEmbed('url="https://youtu.be/iGgug8_Tn1M" as-image');

    Queue::assertNothingPushed();
});

it('keeps stored thumbnails when unused media files are pruned', function (): void {
    $paths = app(MediaPaths::class);
    Storage::disk('public')->put($paths->path('embeds/youtube-iGgug8_Tn1M.jpg'), jpeg(1280, 720));
    Storage::disk('public')->put($paths->path('embeds/youtube-iGgug8_Tn1M.640x360.jpg'), jpeg(640, 360));
    Storage::disk('public')->put($paths->path('42/unused.jpg'), jpeg(10, 10));

    $result = lynx()->run(PruneMedia::class, ['older_than_hours' => 0]);

    expect($result->value)->toBe(['deleted' => 1]);
    Storage::disk('public')->assertExists($paths->path('embeds/youtube-iGgug8_Tn1M.jpg'));
    Storage::disk('public')->assertExists($paths->path('embeds/youtube-iGgug8_Tn1M.640x360.jpg'));
    Storage::disk('public')->assertMissing($paths->path('42/unused.jpg'));
});

it('queues a thumbnail again when its file is gone and its size is still known', function (): void {
    $embed = VideoEmbed::parse('https://youtu.be/iGgug8_Tn1M');
    app(EmbedThumbnails::class)->store($embed, jpeg(1280, 720), 1280, 720);
    Storage::disk('public')->delete(app(MediaPaths::class)->path($embed->thumbnailFile()));

    $html = renderEmbed('url="https://youtu.be/iGgug8_Tn1M" as-image :width="640"');

    expect($html)->toContain('data-lynx-embed-open')->not->toContain('<img')
        ->and(request()->attributes->get(PageCache::SKIP))->toBeTrue();
    Queue::assertPushed(FetchEmbedThumbnail::class, 1);
});
