<?php

declare(strict_types=1);

/*
 * Unsaved changes on the admin's edit screens (issue #294): a bar shows while there are changes,
 * with Discard and the screen's own save button, and leaving the screen with changes asks first.
 */

/** How many unsaved changes bars show. */
const VISIBLE_BARS = "[...document.querySelectorAll('[data-unsaved-bar]')].filter((bar) => getComputedStyle(bar).display !== 'none').length";

/** Whether leaving now would ask first: a beforeunload event the screen cancels. */
const LEAVING_ASKS = "(() => { const event = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(event); return event.defaultPrevented })()";

beforeEach(function (): void {
    signInSite();
    $this->actingAs(browserUser('ana@example.com'));
});

it('shows no bar until something changes', function (): void {
    visit('/lynx/languages/pt/edit')
        ->assertMissing('[data-unsaved-bar]')
        ->fill('#language-name', 'Portuguese')
        ->assertVisible('[data-unsaved-bar]');
});

it('hides the bar when the value is changed back', function (): void {
    visit('/lynx/languages/pt/edit')
        ->fill('#language-name', 'Portuguese')
        ->assertVisible('[data-unsaved-bar]')
        ->fill('#language-name', 'Português')
        ->assertMissing('[data-unsaved-bar]');
});

it('saves through the bar with the screen\'s own save button', function (): void {
    visit('/lynx/languages/pt/edit')
        ->fill('#language-name', 'Portuguese')
        ->click('[data-unsaved-save]')
        ->assertMissing('[data-unsaved-bar]');

    expect(lynx()->languages->get('pt')?->name)->toBe('Portuguese');
});

it('puts the loaded values back on discard', function (): void {
    visit('/lynx/languages/pt/edit')
        ->fill('#language-name', 'Portuguese')
        ->click('[data-unsaved-discard]')
        ->assertValue('#language-name', 'Português')
        ->assertMissing('[data-unsaved-bar]');

    expect(lynx()->languages->get('pt')?->name)->toBe('Português');
});

it('asks before the tab closes only when there are changes', function (): void {
    $page = visit('/lynx/languages/pt/edit')->assertScript(LEAVING_ASKS, false);

    $page->fill('#language-name', 'Portuguese')->assertScript(LEAVING_ASKS, true);
});

it('stays on the screen when leaving inside the admin is not confirmed', function (): void {
    $page = visit('/lynx/languages/pt/edit')->fill('#language-name', 'Portuguese');
    $page->script('(() => { window.confirm = () => false })()');
    $page->script("Livewire.navigate('/lynx/pages')");

    $page->wait(1)->assertPathIs('/lynx/languages/pt/edit')->assertValue('#language-name', 'Portuguese');
});

it('leaves inside the admin without asking when nothing changed', function (): void {
    $page = visit('/lynx/languages/pt/edit');
    $page->script('(() => { window.asked = 0; window.confirm = () => { window.asked++; return false } })()');
    $page->script("Livewire.navigate('/lynx/pages')");

    $page->wait(1)->assertPathIs('/lynx/pages')->assertScript('window.asked', 0);
});

it('shows a page\'s edits in the editor and names its save button', function (): void {
    $courses = (int) lynx()->pages->get('/courses/')?->id;

    visit("/lynx/pages/{$courses}/edit")
        ->assertMissing('[data-unsaved-bar]')
        ->fill('#input-title-default', 'All courses')
        ->assertVisible('[data-unsaved-bar]')
        ->assertScript("document.querySelector('[data-unsaved-save]').textContent.trim() === document.querySelector('[data-lynx-save] button').textContent.trim()");
});

it('saves a field through the bar with the header\'s save button', function (): void {
    visit('/lynx/fields/summary/edit')
        ->assertMissing('[data-unsaved-bar]')
        ->fill('#field-label', 'Short summary')
        ->assertVisible('[data-unsaved-bar]')
        ->click('[data-unsaved-save]')
        ->assertMissing('[data-unsaved-bar]');

    expect(lynx()->fields->get('summary')?->label)->toBe('Short summary');
});

it('offers no save button in the bar where a screen saves each part on its own', function (): void {
    visit('/lynx/templates/course/edit')
        ->fill('#template-label', 'Training course')
        ->assertVisible('[data-unsaved-bar]')
        ->assertVisible('[data-unsaved-discard]')
        ->assertMissing('[data-unsaved-save]');
});

it('saves the cache rules through the bar with the save button outside their form', function (): void {
    visit(route('lynx.admin.page-cache', absolute: false))
        ->click('[data-cache-tab="rules"]')
        ->fill('#cache-default-lifetime', '120')
        ->assertVisible('[data-unsaved-save]')
        ->click('[data-unsaved-save]')
        ->assertMissing('[data-unsaved-bar]');
});

it('shows the bar for a menu item once it changes, and not when it is only opened', function (): void {
    lynx()->menus()->create('top', 'Top');
    $top = (int) lynx()->menus()->page('top')?->id;

    visit(route('lynx.admin.menus.edit', $top, absolute: false))
        ->click('[data-add-item]')
        ->assertVisible('#item-form-title')
        ->assertMissing('[data-unsaved-bar]')
        ->fill('#item-label-default', 'About')
        ->assertVisible('[data-unsaved-bar]');
});

it('keeps each form\'s changes apart on a screen with two forms', function (): void {
    visit('/lynx/general')
        ->assertScript(VISIBLE_BARS, 0)
        ->fill('#branding-name', 'Castor & Otters')
        ->assertScript(VISIBLE_BARS, 1);
});

it('shows no bar when the config turns it off, and still asks before leaving', function (): void {
    config(['lynx-admin.unsaved_bar' => false]);

    visit('/lynx/languages/pt/edit')
        ->fill('#language-name', 'Portuguese')
        ->assertScript(LEAVING_ASKS, true)
        ->assertScript("document.querySelector('[data-unsaved-bar]') === null", true);
});
