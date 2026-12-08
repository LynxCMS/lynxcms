<?php

declare(strict_types=1);

namespace LynxCms\Admin\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use LynxCms\Admin\AdminAccess;
use LynxCms\Admin\Editor\ActivityEntry;
use LynxCms\Admin\Editor\ActorNames;
use LynxCms\Admin\Livewire\Concerns\Notifies;
use LynxCms\Core\Activity\ActivityEvent;
use LynxCms\Core\Pages\PageStatus;

/**
 * The read only part of the Settings tab: the page's old URLs and whether they still redirect,
 * and its activity. The References tab lists the pages that link to it. Reloads whenever the
 * settings change the page.
 *
 * @internal
 */
final class PageHistory extends Component
{
    use Notifies;

    /** The last notice, for screen readers and tests. */
    public ?string $status = null;

    public const int ACTIVITY_PER_PAGE = 20;

    #[Locked]
    public int $pageId;

    #[Locked]
    public int $activityLimit = self::ACTIVITY_PER_PAGE;

    /** Runs on mount and on every Livewire update, so the gate also guards /livewire/update. */
    public function boot(AdminAccess $access): void
    {
        $access->authorizeScreen();
    }

    public function showMoreActivity(): void
    {
        $this->activityLimit += self::ACTIVITY_PER_PAGE;
    }

    /** Deleting goes through redirects.delete; a refusal (locked page, unknown path) shows as an error. */
    public function deleteRedirect(string $language, string $path): void
    {
        lynx()->pages->deleteRedirect($this->pageId, $path, $language);
        $this->notify(__('lynx-admin::settings.redirects.deleted'));
    }

    /** The settings renamed, moved or changed the page: rendering again picks it up. */
    #[On('lynx-page-changed')]
    public function refresh(): void {}

    public function render(): View
    {
        // One more than shown tells whether "Show more" has anything to add.
        $activity = lynx()->pages->activity($this->pageId, $this->activityLimit + 1);
        $names = new ActorNames;

        return view('lynx-admin::livewire.page-history', [
            'redirects' => lynx()->pages->redirects($this->pageId),
            // A page without a URL has no old URLs to send on.
            'hasUrl' => lynx()->pages->get($this->pageId)?->template()->hasUrl() ?? true,
            'isLocked' => lynx()->pages->get($this->pageId)?->hasStatus(PageStatus::LOCKED) ?? true,
            'activity' => array_map(fn (ActivityEvent $event): array => ActivityEntry::from($event, $names), array_slice($activity, 0, $this->activityLimit)),
            'hasMoreActivity' => count($activity) > $this->activityLimit,
        ]);
    }
}
