<?php

declare(strict_types=1);

use LynxCms\Core\Actions\Pages\SavePage;

/*
 * A URL field shows a playable preview above itself when its address is a video on YouTube,
 * Vimeo, Dailymotion, Loom or X. The player's address is built from the video's id alone.
 */

/** The preview player's src, or null without one. */
const PREVIEW_SRC = "document.querySelector('[data-video-preview] iframe')?.getAttribute('src') ?? null";

beforeEach(function (): void {
    signInSite();
    lynx()->fields->add('video', 'url');
    lynx()->templates->update('course', ['add' => ['video']]);
    $this->pageId = (int) createCourses('alpha')['alpha']->id;
    $this->actingAs(browserUser('ana@example.com'));
});

it('previews a video address as it is typed', function (string $address, string $player): void {
    visit("/lynx/pages/{$this->pageId}/edit")
        ->assertMissing('[data-video-preview] iframe')
        ->fill('#input-video-default', $address)
        ->assertScript(PREVIEW_SRC, $player);
})->with([
    ...videoAddresses(),
    // The editor previews posts on X; <x-lynx-embed> leaves them out (ADR-0168).
    'X' => ['https://x.com/n8n_io/status/2131359055113584799/video/1', 'https://platform.twitter.com/embed/Tweet.html?id=2131359055113584799&dnt=true'],
    'Twitter' => ['https://twitter.com/n8n_io/status/2131359055113584799', 'https://platform.twitter.com/embed/Tweet.html?id=2131359055113584799&dnt=true'],
]);

it('shows no preview for other addresses', function (string $address): void {
    visit("/lynx/pages/{$this->pageId}/edit")
        ->fill('#input-video-default', $address)
        ->assertScript(PREVIEW_SRC, null);
})->with([
    ...otherAddresses(),
    'an X profile' => ['https://x.com/n8n_io'],
]);

it('previews a saved video address when the editor opens', function (): void {
    lynx()->run(SavePage::class, ['id' => $this->pageId, 'values' => ['video' => 'https://vimeo.com/76979871']]);

    visit("/lynx/pages/{$this->pageId}/edit")->assertScript(PREVIEW_SRC, 'https://player.vimeo.com/video/76979871?dnt=1');
});
