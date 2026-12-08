<?php

declare(strict_types=1);

/*
 * A save that opens another screen keeps its green notice for that screen, also when Livewire
 * opens it without a full page load (wire:navigate).
 */

beforeEach(function (): void {
    signInSite();
    $this->actingAs(browserUser('ana@example.com'));
});

it('shows the notice of a deleted menu on the menu list it returns to', function (): void {
    lynx()->menus()->create('top', 'Top');
    $top = (int) lynx()->menus()->page('top')?->id;

    $page = visit(route('lynx.admin.menus.edit', $top, absolute: false));
    $page->script("(async () => { const editor = Livewire.all().find((component) => component.name === 'lynx-menus.editor'); await editor.\$wire.deleteMenu(); await editor.\$wire.deleteMenu() })()");

    $page->assertVisible('[data-flashed-notice="success"]')
        ->assertVisible('.lynx-notice[data-type="success"]')
        ->assertPathIs(route('lynx.admin.menus', absolute: false));
});
