<?php

declare(strict_types=1);

/*
 * Unsaved changes on the admin's edit screens (issue #294): a bar counts the changes and offers
 * Discard and the screen's own save button, and leaving the screen with changes asks first.
 */

/** Whether leaving now would ask first: a beforeunload event the screen cancels. */
const LEAVING_ASKS = "(() => { const event = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(event); return event.defaultPrevented })()";

beforeEach(function (): void {
    signInSite();
    $this->actingAs(browserUser('ana@example.com'));
});

it('shows no bar until something changes, then counts the changes', function (): void {
    $page = visit('/lynx/languages/pt/edit')->assertMissing('[data-unsaved-bar]');

    $page->fill('#language-name', 'Portuguese')
        ->assertVisible('[data-unsaved-bar]')
        ->assertAttribute('[data-unsaved-bar]', 'data-unsaved-count', '1')
        ->fill('#language-label', 'PT')
        ->assertAttribute('[data-unsaved-bar]', 'data-unsaved-count', '2');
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

it('counts a page\'s edits in the editor and names its save button', function (): void {
    $courses = (int) lynx()->pages->get('/courses/')?->id;

    visit("/lynx/pages/{$courses}/edit")
        ->assertMissing('[data-unsaved-bar]')
        ->fill('#input-title-default', 'All courses')
        ->assertAttribute('[data-unsaved-bar]', 'data-unsaved-count', '1')
        ->assertScript("document.querySelector('[data-unsaved-save]').textContent.trim() === document.querySelector('[data-lynx-save] button').textContent.trim()");
});

it('saves a field through the bar with the header\'s save button', function (): void {
    visit('/lynx/fields/summary/edit')
        ->assertMissing('[data-unsaved-bar]')
        ->fill('#field-label', 'Short summary')
        ->assertAttribute('[data-unsaved-bar]', 'data-unsaved-count', '1')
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
