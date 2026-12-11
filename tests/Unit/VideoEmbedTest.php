<?php

declare(strict_types=1);

use LynxCms\Media\Embeds\VideoEmbed;

/*
 * Video addresses read in PHP for <x-lynx-embed> (ADR-0168), with the rules of the editor's
 * preview: the same list of addresses is tested in tests/Browser/VideoPreviewTest.php.
 */

it('builds the player for a video address', function (string $address, string $player): void {
    expect(VideoEmbed::parse($address)?->player())->toBe($player);
})->with(videoAddresses());

it('reads no video from other addresses', function (string $address): void {
    expect(VideoEmbed::parse($address))->toBeNull();
})->with([...otherAddresses(), 'a post on X' => ['https://x.com/n8n_io/status/2131359055113584799/video/1']]);

it('names the thumbnail after the site and the video', function (): void {
    expect(VideoEmbed::parse('https://youtu.be/iGgug8_Tn1M')?->thumbnailFile())->toBe('embeds/youtube-iGgug8_Tn1M.jpg')
        ->and(VideoEmbed::parse('https://vimeo.com/76979871/8272103f6e')?->thumbnailFile())->toBe('embeds/vimeo-76979871.jpg');
});

it('adds autoplay for the dialog', function (): void {
    expect(VideoEmbed::parse('https://youtu.be/iGgug8_Tn1M?t=90')?->player(autoplay: true))->toBe('https://www.youtube-nocookie.com/embed/iGgug8_Tn1M?start=90&autoplay=1')
        ->and(VideoEmbed::parse('https://vimeo.com/76979871')?->player(autoplay: true))->toBe('https://player.vimeo.com/video/76979871?dnt=1&autoplay=1');
});
