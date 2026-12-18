<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LynxCms\Core\Actions\Pages\PublishDraft;
use LynxCms\Core\Actions\Pages\SaveDraft;
use LynxCms\Core\Actions\Pages\SavePage;
use LynxCms\Core\Actions\Runner\ActionResult;
use LynxCms\Core\Pages\Page;

beforeEach(function (): void {
    courseSite();
    createCourses('alpha');
});

function conflictPage(): Page
{
    return lynx()->pages->get('/courses/alpha/') ?? throw new RuntimeException('No alpha.');
}

function conflictDraft(): Page
{
    return lynx()->pages->draft(conflictPage()) ?? throw new RuntimeException('No draft.');
}

/** A save on the live page made while its draft waits. */
function saveConflictLive(array $values): void
{
    lynx()->run(SavePage::class, ['id' => conflictPage()->id, 'values' => $values]);
}

function refusalOf(Closure $run): ValidationException
{
    try {
        $run();
    } catch (ValidationException $exception) {
        return $exception;
    }

    throw new RuntimeException('Expected a conflict.');
}

it('keeps live changes to fields the draft did not change', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['title' => ['default' => 'Alpha draft']]);
    saveConflictLive(['price' => 42]);

    lynx()->pages->publishDraft(conflictPage());

    expect((string) conflictPage()->get('title'))->toBe('Alpha draft')
        ->and(conflictPage()->get('price'))->toBe(42)
        ->and(lynx()->pages->draft(conflictPage()))->toBeNull();
});

it('keeps live changes in a language the draft did not change', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['title' => ['default' => 'Alpha draft']]);
    saveConflictLive(['title' => ['pt' => 'Alfa']]);

    lynx()->pages->publishDraft(conflictPage());

    expect((string) conflictPage()->getLanguageValue('default', 'title'))->toBe('Alpha draft')
        ->and((string) conflictPage()->getLanguageValue('pt', 'title'))->toBe('Alfa');
});

it('refuses to publish over a field changed on both, and changes nothing', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['price' => 20]);
    saveConflictLive(['price' => 30]);

    $exception = refusalOf(fn () => lynx()->pages->publishDraft(conflictPage()));

    expect(array_keys($exception->errors()))->toBe(['conflict'])
        ->and($exception->getMessage())->toContain('price')
        ->and(conflictPage()->get('price'))->toBe(30)
        ->and(conflictDraft()->get('price'))->toBe(20);
});

it('publishes the draft over conflicts when asked to overwrite', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['price' => 20]);
    saveConflictLive(['price' => 30, 'title' => ['default' => 'Live title']]);

    lynx()->pages->publishDraft(conflictPage(), overwrite: true);

    expect(conflictPage()->get('price'))->toBe(20)
        ->and((string) conflictPage()->get('title'))->toBe('Live title');
});

it('sees no conflict when both made the same change', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['price' => 20]);
    saveConflictLive(['price' => 20]);

    lynx()->pages->publishDraft(conflictPage());

    expect(conflictPage()->get('price'))->toBe(20);
});

it('publishes a draft without a starting point over every value, as before', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['price' => 20]);
    // A draft started before starting points were kept, on a page whose revisions were pruned.
    DB::table('lynx_revisions')->delete();
    saveConflictLive(['price' => 30]);
    DB::table('lynx_revisions')->delete();

    lynx()->pages->publishDraft(conflictPage());

    expect(conflictPage()->get('price'))->toBe(20);
});

it('finds the starting point of an older draft in the live page\'s revisions', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['title' => ['default' => 'Alpha draft']]);
    DB::table('lynx_revisions')->where('page_id', conflictDraft()->id)->delete();
    DB::table('lynx_pages')->where('id', conflictDraft()->id)->update(['created_at' => now()->addMinute()]);
    $this->travel(2)->minutes();
    saveConflictLive(['price' => 42]);

    lynx()->pages->publishDraft(conflictPage());

    expect(conflictPage()->get('price'))->toBe(42)
        ->and((string) conflictPage()->get('title'))->toBe('Alpha draft');
});

it('removes the starting point with the draft', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['price' => 20]);
    $draftId = conflictDraft()->id;

    lynx()->pages->discardDraft(conflictPage());

    expect(DB::table('lynx_revisions')->where('page_id', $draftId)->exists())->toBeFalse();
});

it('refuses a draft save over a newer draft save', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['price' => 20]);
    $loaded = conflictDraft()->revision;
    lynx()->pages->saveDraft(conflictPage(), ['price' => 25]);

    $exception = refusalOf(fn (): ActionResult => lynx()->run(SaveDraft::class, ['page' => conflictPage()->id, 'values' => ['price' => 30], 'expected_revision' => $loaded]));

    expect(array_keys($exception->errors()))->toBe(['conflict'])
        ->and(conflictDraft()->get('price'))->toBe(25);
});

it('refuses a first draft save when someone started a draft meanwhile', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['price' => 20]);

    $exception = refusalOf(fn (): ActionResult => lynx()->run(SaveDraft::class, ['page' => conflictPage()->id, 'values' => ['price' => 30], 'expected_revision' => 0]));

    expect(array_keys($exception->errors()))->toBe(['conflict']);
});

it('refuses a draft save when the draft was published meanwhile', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['price' => 20]);
    $loaded = conflictDraft()->revision;
    lynx()->pages->publishDraft(conflictPage());

    $exception = refusalOf(fn (): ActionResult => lynx()->run(SaveDraft::class, ['page' => conflictPage()->id, 'values' => ['price' => 30], 'expected_revision' => $loaded]));

    expect(array_keys($exception->errors()))->toBe(['conflict'])
        ->and(lynx()->pages->draft(conflictPage()))->toBeNull();
});

it('saves a draft when the expected revision is current', function (): void {
    lynx()->run(SaveDraft::class, ['page' => conflictPage()->id, 'values' => ['price' => 20], 'expected_revision' => 0]);
    lynx()->run(SaveDraft::class, ['page' => conflictPage()->id, 'values' => ['price' => 25], 'expected_revision' => conflictDraft()->revision]);

    expect(conflictDraft()->get('price'))->toBe(25);
});

it('dry runs a conflicting publish as a refusal', function (): void {
    lynx()->pages->saveDraft(conflictPage(), ['price' => 20]);
    saveConflictLive(['price' => 30]);

    expect(fn (): ActionResult => lynx()->run(PublishDraft::class, ['page' => conflictPage()->id], dryRun: true))->toThrow(ValidationException::class);
});
