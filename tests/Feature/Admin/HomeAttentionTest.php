<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;
use LynxCms\Admin\Home\AttentionItem;
use LynxCms\Admin\Home\AttentionList;
use LynxCms\Admin\Home\HomeOverview;
use LynxCms\Admin\Home\HomeScreen;
use LynxCms\Core\Pages\Page;
use LynxCms\Core\Support\Tables;

/*
 * Needs attention on the home screen (ADR-0170): one list of what waits for someone, which Lynx and
 * modules add to, each under a key. What is scheduled shows apart, until it is late.
 */

beforeEach(function (): void {
    courseSite();
    $this->actingAs(new GenericUser(['id' => 1]));
    $this->courses = createCourses('alpha', 'beta');
});

/** @return list<string> the keys of the lists that need attention, in order */
function attentionKeys(): array
{
    return array_column(app(HomeScreen::class)->attentionLists(), 'key');
}

/** @return Closure(): AttentionList a list of so many items */
function attentionOf(int $count, ?int $total = null): Closure
{
    $items = array_map(fn (int $number): AttentionItem => new AttentionItem("Item {$number}", '/item/'.$number, 'Waits'), range(1, $count));

    return fn (): AttentionList => new AttentionList($items, $total ?? $count, '/all', 'See the rest');
}

it('says so in one line when nothing needs attention', function (): void {
    $this->get('/lynx')->assertOk()
        ->assertSee('data-home-attention-clear', false)
        ->assertDontSee('data-home-attention=', false)
        ->assertDontSee('data-home-panel="upcoming"', false);
});

it('lists late schedules before drafts', function (): void {
    lynx()->pages->saveDraft($this->courses['beta'], ['title' => 'Beta again']);
    lynx()->pages->schedule($this->courses['alpha'], 'default', unpublishAt: now()->addHour());
    $this->travel(2)->hours();

    expect(attentionKeys())->toBe(['overdue', 'drafts']);
    $this->get('/lynx')->assertOk()
        ->assertSeeInOrder(['data-home-attention="overdue"', 'data-home-attention="drafts"'], false)
        ->assertDontSee('data-home-panel="upcoming"', false);
});

it('gives a schedule a few minutes to run before calling it late', function (): void {
    lynx()->pages->schedule($this->courses['alpha'], 'default', unpublishAt: now()->addHour());
    $this->travel(61)->minutes();

    expect(attentionKeys())->toBe([])->and(app(HomeOverview::class)->upcoming()['total'])->toBe(1);
});

it('says what a late schedule should have done, with a badge only when it failed', function (?string $error, bool $hasBadge): void {
    lynx()->pages->schedule($this->courses['alpha'], 'default', unpublishAt: now()->addHour());
    DB::table(Tables::SCHEDULES)->update(['error' => $error]);
    $this->travel(2)->hours();

    $late = app(HomeScreen::class)->attentionLists()[0]['items'][0];

    expect($late->detail)->toStartWith(__('lynx-admin::home.attention.late.unpublish'))
        ->and($late->badge !== null)->toBe($hasBadge);
})->with(['not run' => [null, false], 'failed' => ['It broke.', true]]);

it('keeps late schedules from crowding out those to come', function (): void {
    $late = createCourses(...array_map(fn (int $number): string => "late-{$number}", range(0, HomeOverview::LIMIT)));
    array_walk($late, fn (Page $page) => lynx()->pages->schedule($page, 'default', unpublishAt: now()->addHour()));
    lynx()->pages->schedule($this->courses['alpha'], 'default', unpublishAt: now()->addDays(3));
    $this->travel(2)->hours();

    expect(array_column(app(HomeOverview::class)->upcoming()['entries'], 'id'))->toBe([(int) $this->courses['alpha']->id])
        ->and(app(HomeOverview::class)->late()['total'])->toBe(HomeOverview::LIMIT + 1);
});

it('shows a few items of each list and links to the rest', function (): void {
    app(HomeScreen::class)->attention('reports', attentionOf(5));

    $response = $this->get('/lynx')->assertOk()->assertSee('data-home-attention-more="reports"', false)->assertSee('href="/all"', false);

    expect(substr_count((string) $response->getContent(), 'data-home-attention="reports"'))->toBe(3);
});

it('links to the rest only when there is more', function (): void {
    app(HomeScreen::class)->attention('reports', attentionOf(3));

    $this->get('/lynx')->assertOk()->assertDontSee('data-home-attention-more', false);
});

it('orders, moves and removes lists by key', function (): void {
    $home = app(HomeScreen::class);
    $home->attention('second', attentionOf(1), order: 80);
    $home->attention('first', attentionOf(1), order: 70);
    $home->attention('gone', attentionOf(1));
    $home->remove('gone');

    expect(attentionKeys())->toBe(['first', 'second']);

    $home->move('second', order: 60);
    expect(attentionKeys())->toBe(['second', 'first']);
});

it('leaves out lists that are null, empty or hidden from the user', function (): void {
    $home = app(HomeScreen::class);
    $home->attention('null', fn (): ?AttentionList => null);
    $home->attention('empty', fn (): AttentionList => new AttentionList([], 0));
    $home->attention('hidden', attentionOf(1), visible: fn (): bool => false);

    expect(attentionKeys())->toBe([]);
});
