<?php

declare(strict_types=1);

namespace LynxCms\Admin\Home;

use Carbon\CarbonImmutable;
use LynxCms\Admin\AdminAccess;
use LynxCms\Admin\Editor\ActivityEntry;
use LynxCms\Admin\Editor\ActorNames;
use LynxCms\Admin\Tree\DefaultPresenter;
use LynxCms\Admin\Tree\TreeFilters;
use LynxCms\Core\Activity\ActivityEvent;
use LynxCms\Core\Models\Language;
use LynxCms\Core\Pages\Page;
use LynxCms\Core\Pages\ScheduleReader;
use LynxCms\Core\Query\PageFinder;
use LynxCms\Core\Query\PageScope;
use LynxCms\Core\Support\Value;

/**
 * What the admin's home screen lists: pages with a draft, the scheduled changes to come or late,
 * and the pages changed last. Each list holds only pages the current user may view, outside the trash,
 * system pages and module branches, as the page tree's filters do (TreeFilters).
 *
 * @phpstan-type Scheduled array{id: int, title: string, url: string, action: string, languages: list<string>, date: string, when: string, at: string, iso: string, failed: bool}
 *
 * @internal
 */
final readonly class HomeOverview
{
    public const int LIMIT = 6;

    /** Scheduled pages read at most: schedules are few, and the list shows the soonest. */
    private const int SCHEDULED_PAGES = 500;

    /** Scheduled changes read at most, counting each language: enough to tell late ones from those to come. */
    private const int SCHEDULED_CHANGES = 2000;

    /** The scheduler runs every minute; a change is late once it has missed a few runs. */
    private const int GRACE_MINUTES = 5;

    /** Activity events read to find the pages changed last; several events often share a page. */
    private const int RECENT_EVENTS = 100;

    private TreeFilters $filters;

    private ?PageScope $scope;

    public function __construct(AdminAccess $access, private ScheduleReader $schedules, private ActorNames $names = new ActorNames)
    {
        $this->scope = $access->viewScope();
        $this->filters = new TreeFilters($this->scope);
    }

    /**
     * @return array{total: int, pages: list<array{id: int, title: string, url: string, date: string|null, changedAt: string|null}>}
     */
    public function drafts(): array
    {
        $found = app(PageFinder::class)->find($this->filters->selector(TreeFilters::DRAFTS).', sort=-modified, limit='.self::LIMIT, scope: $this->scope);
        $pages = [];

        foreach ($found as $page) {
            $changedAt = $page->updatedAt === null ? null : now()->parse($page->updatedAt);
            $pages[] = [...$this->link($page), 'date' => $changedAt?->isoFormat('ll'), 'changedAt' => $changedAt?->isoFormat('llll')];
        }

        return ['total' => $found->total(), 'pages' => $pages];
    }

    /**
     * The soonest scheduled changes still to come, and how many there are.
     *
     * @return array{total: int, entries: list<Scheduled>}
     */
    public function upcoming(): array
    {
        return $this->scheduled(isLate: false);
    }

    /**
     * The scheduled changes that failed or did not happen on time, longest ago first.
     *
     * @return array{total: int, entries: list<Scheduled>}
     */
    public function late(): array
    {
        return $this->scheduled(isLate: true);
    }

    /**
     * The pages changed last, each with its latest change.
     *
     * @return list<array{id: int, title: string, url: string, when: string, at: string, who: string, what: array<string, mixed>}>
     */
    public function recent(): array
    {
        $latest = [];

        foreach (ActivityEvent::query()->where('subject_type', 'page')->orderByDesc('id')->limit(self::RECENT_EVENTS)->get() as $event) {
            $latest[(int) $event->subject_id] ??= $event;
        }

        $pages = $this->pages(array_keys($latest));
        $recent = [];

        foreach ($latest as $id => $event) {
            if (isset($pages[$id]) && count($recent) < self::LIMIT) {
                $recent[] = [...$this->link($pages[$id]), ...ActivityEntry::from($event, $this->names)];
            }
        }

        return $recent;
    }

    /** @return array{total: int, entries: list<Scheduled>} */
    private function scheduled(bool $isLate): array
    {
        $changes = array_values(array_filter($this->changes(), fn (array $change): bool => $isLate === ($change['failed'] || $change['at']->addMinutes(self::GRACE_MINUTES)->isPast())));
        $shown = array_slice($changes, 0, self::LIMIT);
        $pages = $this->pages(array_column($shown, 'page'));
        $entries = [];

        foreach ($shown as ['page' => $id, 'at' => $at, 'action' => $action, 'languages' => $languages, 'failed' => $failed]) {
            if (isset($pages[$id])) {
                $entries[] = [...$this->link($pages[$id]), 'action' => $action, 'languages' => $languages, 'date' => $at->isoFormat('lll'), 'when' => $at->diffForHumans(), 'at' => $at->isoFormat('llll'), 'iso' => $at->toIso8601String(), 'failed' => $failed];
            }
        }

        return ['total' => count($changes), 'entries' => $entries];
    }

    /**
     * Every scheduled change, soonest first. The same change to a page at the same time in several
     * languages is one entry, naming them all.
     *
     * @return list<array{page: int, action: string, at: CarbonImmutable, languages: list<string>, failed: bool}>
     */
    private function changes(): array
    {
        $ids = app(PageFinder::class)->find($this->filters->selector(TreeFilters::SCHEDULED).', limit='.self::SCHEDULED_PAGES, scope: $this->scope)->ids();
        $labels = $this->languageLabels();
        $changes = [];

        foreach ($this->schedules->upcoming($ids, self::SCHEDULED_CHANGES) as $entry) {
            $key = $entry['page'].'|'.$entry['action'].'|'.$entry['at']->getTimestamp();
            $changes[$key] ??= ['page' => $entry['page'], 'action' => $entry['action'], 'at' => $entry['at'], 'languages' => [], 'failed' => false];
            $changes[$key]['failed'] = $changes[$key]['failed'] || $entry['error'] !== null;

            if (isset($labels[$entry['language']])) {
                $changes[$key]['languages'][] = $labels[$entry['language']];
            }
        }

        return array_values($changes);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, Page> the pages among them the lists may show, by id
     */
    private function pages(array $ids): array
    {
        $pages = [];

        foreach (app(PageFinder::class)->find($this->filters->among($ids).', limit='.max(1, count($ids)), scope: $this->scope) as $page) {
            $pages[(int) $page->id] = $page;
        }

        return $pages;
    }

    /**
     * What each language is called, by code; empty on a site with one language, where a schedule
     * always covers the whole page.
     *
     * @return array<string, string>
     */
    private function languageLabels(): array
    {
        if (! lynx()->languages->isMultilingual()) {
            return [];
        }

        return lynx()->languages->all()->mapWithKeys(fn (Language $language): array => [Value::string($language->code) => $language->tabLabel()])->all();
    }

    /** @return array{id: int, title: string, url: string} */
    private function link(Page $page): array
    {
        return ['id' => (int) $page->id, 'title' => (new DefaultPresenter)->title($page), 'url' => route('lynx.admin.pages.edit', $page->id)];
    }
}
