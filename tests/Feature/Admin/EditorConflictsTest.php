<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Livewire\Livewire;
use LynxCms\Admin\Livewire\PageEditor;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Pages\Page;

/*
 * Conflicting edits in the page editor (ADR-0171): a refused save keeps the editor's work, draft
 * saves check the draft's revision, and a draft publish that meets live changes asks what to keep.
 */

beforeEach(function (): void {
    courseSite();
    createCourses('alpha');
    test()->actingAs(new GenericUser(['id' => 1]));
});

function conflictedPage(): Page
{
    return lynx()->pages->get('/courses/alpha') ?? throw new RuntimeException('No alpha.');
}

function conflictEditor(): mixed
{
    return Livewire::test(PageEditor::class, ['pageId' => (int) conflictedPage()->id]);
}

/** A save on the live page from somewhere else, such as another tab. */
function saveElsewhere(array $values): void
{
    lynx()->run(SavePage::class, ['id' => conflictedPage()->id, 'values' => $values]);
}

it('reloads the latest version and keeps the edits not saved yet', function (): void {
    $mine = conflictEditor();
    saveElsewhere(['title' => ['default' => 'Their title']]);

    $mine->set('values.price.default', '400')->call('save')->assertHasErrors('conflict')
        ->assertSeeHtml('wire:click="reloadKeepingEdits"')
        ->assertSeeHtml('wire:click="reload"')
        ->call('reloadKeepingEdits')
        ->assertHasNoErrors()
        ->assertSet('values.title.default', 'Their title')
        ->assertSet('values.price.default', '400')
        ->assertSet('changedByOthers', [])
        ->call('save')
        ->assertHasNoErrors();

    expect(conflictedPage()->price)->toBe(400)
        ->and((string) conflictedPage()->title)->toBe('Their title');
});

it('names the fields someone else changed too', function (): void {
    $mine = conflictEditor();
    saveElsewhere(['price' => 300]);

    $mine->set('values.price.default', '400')->call('save')->assertHasErrors('conflict')
        ->call('reloadKeepingEdits')
        ->assertSet('values.price.default', '400')
        ->assertSet('changedByOthers', ['price'])
        ->assertSeeHtml('data-changed-by-others');
});

it('refuses a draft save over a newer one from another tab', function (): void {
    lynx()->pages->saveDraft(conflictedPage(), ['price' => 5]);
    $first = conflictEditor();
    $second = conflictEditor();

    $first->set('values.price.default', '6')->call('save')->assertHasNoErrors();
    $second->set('values.price.default', '7')->call('save')->assertHasErrors('conflict');

    expect(lynx()->pages->draft(conflictedPage())?->get('price'))->toBe(6);
});

it('refuses a first draft save when another tab started a draft', function (): void {
    $first = conflictEditor();
    $second = conflictEditor();

    $first->set('values.price.default', '6')->call('saveDraft')->assertHasNoErrors();
    $second->set('values.price.default', '7')->call('saveDraft')->assertHasErrors('conflict');

    expect(lynx()->pages->draft(conflictedPage())?->get('price'))->toBe(6);
});

it('lists the values a draft publish would overwrite, and changes nothing', function (): void {
    lynx()->pages->saveDraft(conflictedPage(), ['price' => 20]);
    saveElsewhere(['price' => 30]);

    conflictEditor()->call('publishDraft')
        ->assertSet('draftConflicts', [['kind' => 'value', 'language' => '*', 'key' => 'price', 'path' => []]])
        ->assertSeeHtml('data-draft-conflicts')
        ->assertSeeHtml('wire:click="keepLiveValues"')
        ->assertSeeHtml('wire:click="publishDraftAnyway"');

    expect(conflictedPage()->price)->toBe(30)
        ->and(lynx()->pages->draft(conflictedPage()))->not->toBeNull();
});

it('stops the publish button at a draft conflict', function (): void {
    lynx()->pages->saveDraft(conflictedPage(), ['price' => 20]);
    saveElsewhere(['price' => 30]);

    conflictEditor()->call('publish')->assertSet('draftConflicts', [['kind' => 'value', 'language' => '*', 'key' => 'price', 'path' => []]]);

    expect(conflictedPage()->price)->toBe(30);
});

it('takes the live values into the draft, then publishes the rest', function (): void {
    lynx()->pages->saveDraft(conflictedPage(), ['price' => 20, 'title' => ['default' => 'Draft title']]);
    saveElsewhere(['price' => 30]);

    conflictEditor()->call('publishDraft')
        ->call('keepLiveValues')
        ->assertSet('draftConflicts', [])
        ->assertSet('values.price.default', '30')
        ->call('publishDraft')
        ->assertSet('draftConflicts', []);

    expect(conflictedPage()->price)->toBe(30)
        ->and((string) conflictedPage()->title)->toBe('Draft title')
        ->and(lynx()->pages->draft(conflictedPage()))->toBeNull();
});

it('publishes the draft over the live values when asked', function (): void {
    lynx()->pages->saveDraft(conflictedPage(), ['price' => 20]);
    saveElsewhere(['price' => 30]);

    conflictEditor()->call('publishDraft')->call('publishDraftAnyway')->assertSet('draftConflicts', []);

    expect(conflictedPage()->price)->toBe(20)
        ->and(lynx()->pages->draft(conflictedPage()))->toBeNull();
});

it('keeps someone else\'s edit to another item when it keeps the editor\'s edits', function (): void {
    lynx()->fields->add('quote', 'text', translatable: true);
    lynx()->fields->add('blocks', 'matrix', settings: ['types' => [['slug' => 'quote', 'label' => 'Quote', 'fields' => [['name' => 'quote']]]]]);
    lynx()->templates->update('course', ['add' => ['blocks']]);
    saveElsewhere(['blocks' => [
        ['type' => 'quote', 'values' => ['quote' => ['default' => 'First']]],
        ['type' => 'quote', 'values' => ['quote' => ['default' => 'Second']]],
    ]]);
    $mine = conflictEditor();
    $stored = conflictedPage()->valuesByLanguage()['*']['blocks'];
    $stored[1]['values']['quote']['default'] = 'Second, theirs';
    saveElsewhere(['blocks' => $stored]);

    $mine->set('values.blocks.default.0.values.quote.default', 'First, mine')
        ->call('save')->assertHasErrors('conflict')
        ->call('reloadKeepingEdits')
        ->assertSet('changedByOthers', [])
        ->call('save')
        ->assertHasNoErrors();

    $quotes = array_map(fn (array $item): string => (string) $item['values']['quote']['default'], conflictedPage()->valuesByLanguage()['*']['blocks']);
    expect($quotes)->toBe(['First, mine', 'Second, theirs']);
});
