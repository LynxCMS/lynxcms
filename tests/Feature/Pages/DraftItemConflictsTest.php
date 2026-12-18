<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use LynxCms\Core\Actions\Pages\PublishDraft;
use LynxCms\Core\Actions\Pages\SaveDraft;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Core\Pages\DraftMerger;
use LynxCms\Core\Pages\Page;

/*
 * Drafts merge repeaters and matrices item by item (ADR-0171): two people editing different
 * items of one field do not conflict, and a conflict names the item and subfield.
 */

beforeEach(function (): void {
    courseSite();
    lynx()->fields->add('quote', 'text', translatable: true);
    lynx()->fields->add('blocks', 'matrix', settings: ['types' => [
        ['slug' => 'quote', 'label' => 'Quote', 'fields' => [['name' => 'quote']]],
    ]]);
    lynx()->templates->update('course', ['add' => ['blocks']]);
    createCourses('alpha');
    lynx()->run(SavePage::class, ['id' => itemsPage()->id, 'values' => ['blocks' => [
        ['type' => 'quote', 'values' => ['quote' => ['default' => 'First']]],
        ['type' => 'quote', 'values' => ['quote' => ['default' => 'Second']]],
        ['type' => 'quote', 'values' => ['quote' => ['default' => 'Third']]],
    ]]]);
});

function itemsPage(): Page
{
    return lynx()->pages->get('/courses/alpha/') ?? throw new RuntimeException('No alpha.');
}

/** @return list<array<string, mixed>> the blocks as stored */
function storedBlocks(?Page $page = null): array
{
    return DraftMerger::normal(($page ?? itemsPage())->valuesByLanguage())['*']['blocks'];
}

/** @return list<string> */
function quotes(?Page $page = null): array
{
    return array_map(fn (array $item): string => $item['values']['quote']['default'], storedBlocks($page));
}

function withQuote(array $blocks, int $index, string $quote): array
{
    $blocks[$index]['values']['quote']['default'] = $quote;

    return ['blocks' => $blocks];
}

function saveItemsLive(array $values): void
{
    lynx()->run(SavePage::class, ['id' => itemsPage()->id, 'values' => $values]);
}

it('publishes edits to different items of one field', function (): void {
    $blocks = storedBlocks();
    lynx()->pages->saveDraft(itemsPage(), withQuote($blocks, 0, 'First, drafted'));
    saveItemsLive(withQuote($blocks, 1, 'Second, fixed live'));

    lynx()->pages->publishDraft(itemsPage());

    expect(quotes())->toBe(['First, drafted', 'Second, fixed live', 'Third']);
});

it('keeps the live order while publishing an edit to an item', function (): void {
    $blocks = storedBlocks();
    lynx()->pages->saveDraft(itemsPage(), withQuote($blocks, 0, 'First, drafted'));
    saveItemsLive(['blocks' => array_reverse($blocks)]);

    lynx()->pages->publishDraft(itemsPage());

    expect(quotes())->toBe(['Third', 'Second', 'First, drafted']);
});

it('publishes an item the draft added and keeps one added live', function (): void {
    $blocks = storedBlocks();
    lynx()->pages->saveDraft(itemsPage(), ['blocks' => [...$blocks, ['type' => 'quote', 'values' => ['quote' => ['default' => 'Drafted']]]]]);
    saveItemsLive(['blocks' => [['type' => 'quote', 'values' => ['quote' => ['default' => 'Live']]], ...$blocks]]);

    lynx()->pages->publishDraft(itemsPage());

    expect(quotes())->toBe(['Live', 'First', 'Second', 'Third', 'Drafted']);
});

it('names the item and subfield both changed', function (): void {
    $blocks = storedBlocks();
    lynx()->pages->saveDraft(itemsPage(), withQuote($blocks, 1, 'Second, drafted'));
    saveItemsLive(withQuote($blocks, 1, 'Second, live'));

    expect(fn (): ActionResult => lynx()->run(PublishDraft::class, ['page' => itemsPage()->id]))
        ->toThrow(ValidationException::class, 'blocks › quote 2 › quote (default)');
});

it('keeps the live value of the conflict and the draft\'s other edits', function (): void {
    $blocks = storedBlocks();
    lynx()->pages->saveDraft(itemsPage(), withQuote(withQuote($blocks, 0, 'First, drafted')['blocks'], 1, 'Second, drafted'));
    saveItemsLive(withQuote($blocks, 1, 'Second, live'));
    $draft = lynx()->pages->draft(itemsPage()) ?? throw new RuntimeException('No draft.');

    lynx()->run(SaveDraft::class, ['page' => itemsPage()->id, ...array_filter(app(DraftMerger::class)->keepLive(itemsPage(), $draft))]);
    lynx()->pages->publishDraft(itemsPage());

    expect(quotes())->toBe(['First, drafted', 'Second, live', 'Third']);
});

it('removes an item the draft removed when the live page left it alone', function (): void {
    $blocks = storedBlocks();
    lynx()->pages->saveDraft(itemsPage(), ['blocks' => [$blocks[0], $blocks[2]]]);
    saveItemsLive(withQuote($blocks, 0, 'First, fixed live'));

    lynx()->pages->publishDraft(itemsPage());

    expect(quotes())->toBe(['First, fixed live', 'Third']);
});
