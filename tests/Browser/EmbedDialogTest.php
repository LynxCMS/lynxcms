<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

/*
 * <x-lynx-embed as-image> on a visitor's page (ADR-0168): the play button opens the player in a
 * dialog, and closing the dialog removes the player, so the video stops.
 */

/** How many players the page holds. */
const PLAYERS = "document.querySelectorAll('[data-lynx-embed-frame] iframe').length";

beforeEach(function (): void {
    Queue::fake();
    Route::get('/embed-page', fn (): string => Blade::render('<!doctype html><html lang="en"><body><x-lynx-embed url="https://vimeo.com/76979871" as-image title="Launch" /></body></html>'));
});

it('plays the video in a dialog and removes the player when it closes', function (): void {
    $page = visit('/embed-page')->assertScript(PLAYERS, 0);

    $page->click('[data-lynx-embed-open]')
        ->assertScript("document.querySelector('[data-lynx-embed-dialog]').open", true)
        ->assertScript("document.querySelector('[data-lynx-embed-frame] iframe').getAttribute('src')", 'https://player.vimeo.com/video/76979871?dnt=1&autoplay=1');

    $page->click('.lynx-embed-close')
        ->assertScript("document.querySelector('[data-lynx-embed-dialog]').open", false)
        ->assertScript(PLAYERS, 0);
});

it('closes the dialog on Escape and removes the player', function (): void {
    visit('/embed-page')
        ->click('[data-lynx-embed-open]')
        ->keys('[data-lynx-embed-dialog]', 'Escape')
        ->assertScript("document.querySelector('[data-lynx-embed-dialog]').open", false)
        ->assertScript(PLAYERS, 0);
});
