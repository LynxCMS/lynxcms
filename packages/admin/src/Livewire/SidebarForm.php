<?php

declare(strict_types=1);

namespace LynxCms\Admin\Livewire;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Component;
use LynxCms\Admin\AdminAccess;
use LynxCms\Admin\Livewire\Concerns\Notifies;
use LynxCms\Admin\Navigation;
use LynxCms\Admin\Sidebar\SaveSidebar;
use LynxCms\Admin\Sidebar\SidebarDraft;
use LynxCms\Admin\Sidebar\SidebarLayout;
use LynxCms\Core\Support\Value;

/**
 * Settings > Sidebar (ADR-0169): the order of the sidebar's links, their sections and the hidden
 * ones, for everyone. Changes are kept here until saved with admin.sidebar. It lists every link,
 * those the current user may not open too, as the layout is for all users.
 *
 * @phpstan-import-type Item from Navigation
 * @phpstan-import-type Group from Navigation
 * @phpstan-import-type Entry from SidebarLayout
 *
 * @internal
 */
final class SidebarForm extends Component
{
    use Notifies;

    /** Starts the key of a section the site adds, so a module's section never has the same one. */
    private const string OWN_SECTION = 'own-';

    /** @var list<Entry> */
    public array $entries = [];

    /** @var list<string> routes of the hidden links */
    public array $hidden = [];

    /** @var array<string, string> names of the site's own sections, by key */
    public array $labels = [];

    public string $newSection = '';

    public ?string $status = null;

    private Navigation $navigation;

    /** Runs on mount and on every Livewire update, so the checks also guard /livewire/update. */
    public function boot(AdminAccess $access, Navigation $navigation): void
    {
        $access->authorizeScreen(SaveSidebar::PERMISSION, Value::string(__('lynx-admin::sidebar.denied')));
        $this->navigation = $navigation;
    }

    public function mount(): void
    {
        $saved = SidebarLayout::saved();
        $this->show($saved ?? SidebarLayout::of($this->navigation->defaultMenu()));
        $this->hidden = array_values(array_intersect($saved->hidden ?? [], array_column($this->links(), 'route')));
    }

    /** wire:sort handler: $section is the key of the section dropped into, or empty outside sections. */
    public function sort(string $key, int $position, string $section = ''): void
    {
        $this->edit(fn (SidebarDraft $draft) => $draft->place($key, $position, $section === '' ? null : $section));
    }

    public function step(string $key, int $by): void
    {
        $this->edit(fn (SidebarDraft $draft) => $draft->step($key, $by));
    }

    /** Moves a link to the end of a section, or of the sidebar when empty. */
    public function moveTo(string $route, string $section): void
    {
        $this->sort($route, PHP_INT_MAX, $section);
    }

    public function toggle(string $route): void
    {
        if ($route !== SidebarLayout::ROUTE) {
            $this->hidden = in_array($route, $this->hidden, true) ? array_values(array_diff($this->hidden, [$route])) : [...$this->hidden, $route];
        }
    }

    public function addSection(): void
    {
        $this->validate(['newSection' => ['required', 'string', 'max:'.SaveSidebar::MAX_LABEL]], attributes: ['newSection' => Value::string(__('lynx-admin::sidebar.section.name'))]);
        $label = trim($this->newSection);
        $this->edit(fn (SidebarDraft $draft) => $draft->add(self::OWN_SECTION.Str::lower(Str::random(8)), $label));
        $this->newSection = '';
    }

    public function removeSection(string $section): void
    {
        $this->edit(fn (SidebarDraft $draft) => $draft->remove($section));
    }

    public function save(): void
    {
        $this->validate(['labels.*' => ['required', 'string', 'max:'.SaveSidebar::MAX_LABEL]], attributes: ['labels.*' => Value::string(__('lynx-admin::sidebar.section.name'))]);
        lynx()->run(SaveSidebar::class, ['entries' => $this->named()->entries, 'hidden' => $this->hidden]);
        $this->reload(__('lynx-admin::sidebar.saved'));
    }

    public function restore(): void
    {
        lynx()->run(SaveSidebar::class, ['entries' => null]);
        $this->reload(__('lynx-admin::sidebar.restored'));
    }

    public function render(): View
    {
        $menu = $this->named()->place($this->links(), $this->navigation->groups());

        return view('lynx-admin::livewire.sidebar-form', [
            'menu' => $menu,
            'sections' => array_column(array_filter($menu, fn (array $entry): bool => isset($entry['items'])), 'label', 'key'),
            'ownRoute' => SidebarLayout::ROUTE,
            'isArranged' => SidebarLayout::saved() instanceof SidebarLayout,
        ]);
    }

    /** The sidebar is outside this component, so the whole screen loads again to show it. */
    private function reload(string $message): void
    {
        $this->notifyAfterRedirect($message);
        $this->redirectRoute(SidebarLayout::ROUTE);
    }

    /** @param  callable(SidebarDraft): void  $change */
    private function edit(callable $change): void
    {
        $draft = new SidebarDraft($this->named()->entries);
        $change($draft);
        $this->show(new SidebarLayout($draft->entries));
    }

    /** Keeps a layout in the form with every link and section in it, so positions match the list on screen. */
    private function show(SidebarLayout $layout): void
    {
        $this->entries = SidebarLayout::of($layout->place($this->links(), $this->navigation->groups()))->entries;
        $this->labels = [];

        foreach ($this->entries as $entry) {
            if (isset($entry['group']) && ! isset($this->navigation->groups()[$entry['group']])) {
                $this->labels[$entry['group']] = (string) $entry['label'];
            }
        }
    }

    /** The layout on screen, its own sections named as typed. */
    private function named(): SidebarLayout
    {
        $layout = SidebarLayout::fromArray($this->entries);

        return new SidebarLayout(array_map(fn (array $entry): array => isset($entry['group'], $this->labels[$entry['group']])
            ? ['label' => $this->labels[$entry['group']] !== '' ? $this->labels[$entry['group']] : $entry['label']] + $entry
            : $entry, $layout->entries));
    }

    /** @return list<Item> the links whose screens exist */
    private function links(): array
    {
        return array_values(array_filter($this->navigation->registered(), fn (array $item): bool => Route::has($item['route'])));
    }
}
