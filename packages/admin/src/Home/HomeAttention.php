<?php

declare(strict_types=1);

namespace LynxCms\Admin\Home;

use LynxCms\Admin\Tree\TreeFilters;
use LynxCms\Core\Support\Value;

/**
 * Lynx's own lists in the home screen's "Needs attention": scheduled changes that failed or did
 * not happen on time, and pages with a draft.
 *
 * @internal
 */
final readonly class HomeAttention
{
    public function __construct(private HomeOverview $overview) {}

    public function late(): AttentionList
    {
        $late = $this->overview->late();

        return $this->list('overdue', TreeFilters::SCHEDULED, $late['total'], array_map(fn (array $entry): AttentionItem => new AttentionItem(
            $entry['title'],
            $entry['url'],
            ScheduleWording::late($entry['action'], $entry['languages']),
            aside: $entry['when'],
            asideTitle: $entry['at'],
            badge: $entry['failed'] ? Value::string(__('lynx-admin::home.attention.failed')) : null,
        ), $late['entries']));
    }

    public function drafts(): AttentionList
    {
        $drafts = $this->overview->drafts();

        return $this->list('drafts', TreeFilters::DRAFTS, $drafts['total'], array_map(fn (array $page): AttentionItem => new AttentionItem(
            $page['title'],
            $page['url'],
            Value::string(__('lynx-admin::home.attention.draft')),
            aside: $page['date'],
            asideTitle: $page['changedAt'],
        ), $drafts['pages']));
    }

    /** @param  list<AttentionItem>  $items */
    private function list(string $kind, string $filter, int $total, array $items): AttentionList
    {
        return new AttentionList($items, $total, route('lynx.admin.pages', ['filter' => $filter]), trans_choice('lynx-admin::home.attention.more.'.$kind, $total));
    }
}
