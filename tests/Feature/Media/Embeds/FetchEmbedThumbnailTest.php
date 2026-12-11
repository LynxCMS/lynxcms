<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use LynxCms\Media\Downloads\HostResolver;
use LynxCms\Media\Embeds\EmbedThumbnails;
use LynxCms\Media\Embeds\FetchEmbedThumbnail;
use LynxCms\Media\Embeds\VideoEmbed;
use LynxCms\Media\MediaPaths;

/*
 * A video's thumbnail from its site (ADR-0168), downloaded once and stored as a JPEG on the
 * public media disk, for <x-lynx-embed>'s picture.
 */
beforeEach(function (): void {
    Storage::fake('public');
    app()->instance(HostResolver::class, new class implements HostResolver
    {
        public function addresses(string $host): array
        {
            return ['93.184.216.34'];
        }
    });
});

function fetchThumbnail(string $address): void
{
    new FetchEmbedThumbnail($address)->handle(app(EmbedThumbnails::class));
}

function storedThumbnail(string $file): ?array
{
    $path = app(MediaPaths::class)->path($file);

    return Storage::disk('public')->exists($path) ? getimagesizefromstring(Storage::disk('public')->get($path)) ?: null : null;
}

it('stores YouTube\'s largest thumbnail', function (): void {
    Http::fake(['i.ytimg.com/vi/iGgug8_Tn1M/maxresdefault.jpg' => Http::response(jpeg(1280, 720))]);

    fetchThumbnail('https://youtu.be/iGgug8_Tn1M');

    expect(storedThumbnail('embeds/youtube-iGgug8_Tn1M.jpg'))->toMatchArray([0 => 1280, 1 => 720, 'mime' => 'image/jpeg']);
});

it('falls back to YouTube\'s smaller thumbnail', function (): void {
    Http::fake([
        'i.ytimg.com/vi/iGgug8_Tn1M/maxresdefault.jpg' => Http::response('', 404),
        'i.ytimg.com/vi/iGgug8_Tn1M/hqdefault.jpg' => Http::response(jpeg(480, 360)),
    ]);

    fetchThumbnail('https://youtu.be/iGgug8_Tn1M');

    expect(storedThumbnail('embeds/youtube-iGgug8_Tn1M.jpg')[0] ?? null)->toBe(480);
});

it('reads Vimeo\'s thumbnail from its oEmbed answer', function (): void {
    Http::fake([
        'vimeo.com/api/oembed.json*' => Http::response(['thumbnail_url' => 'https://i.vimeocdn.com/video/452001751-d_1280']),
        'i.vimeocdn.com/*' => Http::response(jpeg(1280, 720)),
    ]);

    fetchThumbnail('https://vimeo.com/76979871/8272103f6e');

    expect(storedThumbnail('embeds/vimeo-76979871.jpg'))->toMatchArray([0 => 1280, 'mime' => 'image/jpeg']);
    Http::assertSent(fn ($request): bool => str_contains(urldecode($request->url()), 'url=https://vimeo.com/76979871/8272103f6e'));
});

it('stores nothing and remembers the failure when the answer is no image', function (): void {
    Http::fake(['*' => Http::response('<svg xmlns="http://www.w3.org/2000/svg"/>')]);

    fetchThumbnail('https://www.dailymotion.com/video/x8abc12');

    expect(storedThumbnail('embeds/dailymotion-x8abc12.jpg'))->toBeNull()
        ->and(app(EmbedThumbnails::class)->hasFailed(VideoEmbed::parse('https://www.dailymotion.com/video/x8abc12')))->toBeTrue();
});

it('downloads nothing when URL downloads are turned off', function (): void {
    config(['lynx-media.downloads.enabled' => false]);
    Http::fake();

    fetchThumbnail('https://youtu.be/iGgug8_Tn1M');

    Http::assertNothingSent();
});
