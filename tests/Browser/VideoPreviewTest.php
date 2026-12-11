<?php

declare(strict_types=1);

use LynxCms\Core\Actions\Pages\SavePage;

/*
 * A URL field shows a playable preview above itself when its address is a video on YouTube,
 * Vimeo, Dailymotion or Loom. The player's address is built from the video's id alone.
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
    'YouTube' => ['https://www.youtube.com/watch?v=iGgug8_Tn1M', 'https://www.youtube-nocookie.com/embed/iGgug8_Tn1M'],
    'YouTube with a start time' => ['https://youtu.be/iGgug8_Tn1M?t=1m30s', 'https://www.youtube-nocookie.com/embed/iGgug8_Tn1M?start=90'],
    'YouTube Shorts' => ['https://youtube.com/shorts/iGgug8_Tn1M', 'https://www.youtube-nocookie.com/embed/iGgug8_Tn1M'],
    'Vimeo' => ['https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871?dnt=1'],
    'Vimeo, unlisted' => ['https://vimeo.com/76979871/8272103f6e', 'https://player.vimeo.com/video/76979871?dnt=1&h=8272103f6e'],
    'Dailymotion' => ['https://www.dailymotion.com/video/x8abc12', 'https://www.dailymotion.com/embed/video/x8abc12'],
    'Loom' => ['https://www.loom.com/share/0123456789abcdef0123456789abcdef', 'https://www.loom.com/embed/0123456789abcdef0123456789abcdef'],
]);

it('shows no preview for other addresses', function (string $address): void {
    visit("/lynx/pages/{$this->pageId}/edit")
        ->fill('#input-video-default', $address)
        ->assertScript(PREVIEW_SRC, null);
})->with([
    'another site' => ['https://example.com/watch?v=iGgug8_Tn1M'],
    'a look-alike host' => ['https://youtube.com.example.com/watch?v=iGgug8_Tn1M'],
    'an id with other characters' => ['https://www.youtube.com/watch?v=iGgug8"><b>'],
    'not an address' => ['iGgug8_Tn1M'],
]);

it('previews a saved video address when the editor opens', function (): void {
    lynx()->run(SavePage::class, ['id' => $this->pageId, 'values' => ['video' => 'https://vimeo.com/76979871']]);

    visit("/lynx/pages/{$this->pageId}/edit")->assertScript(PREVIEW_SRC, 'https://player.vimeo.com/video/76979871?dnt=1');
});
