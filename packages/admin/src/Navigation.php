<?php

declare(strict_types=1);

namespace LynxCms\Admin;

use Closure;
use LynxCms\Admin\Sidebar\SidebarLayout;

/**
 * Links in the admin's sidebar. Modules add their screens in a service provider:
 * app(Navigation::class)->add('Menus', 'lynx.admin.menus', order: 20, icon: 'menu').
 * Setup screens go in a group, which the sidebar shows as a closed section until opened:
 * ->add('SEO', 'lynx.admin.seo', group: Navigation::SETTINGS). A label can be a translation key
 * ("acme::nav.reports"): it is read when the sidebar shows, in the admin's language (ADR-0097).
 *
 * @phpstan-type Item array{label: string, route: string, order: int, visible: (Closure(): bool)|null, icon: string|null, badge: (Closure(): (int|string|null))|null, group: string|null, shortcut: string|null}
 * @phpstan-type Group array{key: string, label: string, order: int, icon: string|null, items: list<Item>}
 *
 * @api
 */
final class Navigation
{
    /** Fields, templates, languages and the modules' site settings. */
    public const string SETTINGS = 'settings';

    /** Roles and users. */
    public const string ACCESS = 'access';

    /** @var list<Item> */
    private array $items = [];

    /** @var array<string, array{key: string, label: string, order: int, icon: string|null}> */
    private array $groups = [];

    /**
     * $visible: shown only when it returns true, e.g. for screens some users may not open.
     * $icon: a Lucide icon name (https://lucide.dev/icons), e.g. "folder-tree".
     * $badge: a count or short text beside the label, e.g. new form submissions; 0 and null hide it.
     *   A Livewire screen that changes it updates the sidebar without a reload:
     *   $this->dispatch('lynx-nav-badge', route: 'lynx.admin.forms', value: 3).
     * $group: the key of a group the item belongs to, e.g. Navigation::SETTINGS; an unknown
     * group puts the item outside groups.
     * $shortcut: the letter that, after "g", opens the screen from the keyboard (shortcuts.js).
     */
    public function add(string $label, string $route, int $order = 100, ?Closure $visible = null, ?string $icon = null, ?Closure $badge = null, ?string $group = null, ?string $shortcut = null): self
    {
        $this->items[] = ['label' => $label, 'route' => $route, 'order' => $order, 'visible' => $visible, 'icon' => $icon, 'badge' => $badge, 'group' => $group, 'shortcut' => $shortcut];

        return $this;
    }

    /** A section of the sidebar; $order places it among the items outside groups. */
    public function group(string $key, string $label, int $order = 100, ?string $icon = null): self
    {
        $this->groups[$key] = ['key' => $key, 'label' => $label, 'order' => $order, 'icon' => $icon];

        return $this;
    }

    /**
     * What the sidebar shows, in order: items outside groups, and groups holding the items the
     * current user may see. Groups with none are left out. A site that arranged its sidebar
     * (ADR-0169) gets its own order, sections and hidden links.
     *
     * @return list<Item|Group>
     */
    public function menu(): array
    {
        $layout = SidebarLayout::saved();
        $items = $this->translatedItems(array_filter($this->items, fn (array $item): bool => $item['visible'] === null || ($item['visible'])() === true));

        return $layout instanceof SidebarLayout ? $layout->arrange($items, $this->groups()) : $this->inDefaultOrder($items);
    }

    /**
     * Every link added, whoever may see it, in the default order: what the Sidebar screen arranges.
     *
     * @return list<Item>
     *
     * @internal
     */
    public function registered(): array
    {
        return $this->flat($this->defaultMenu());
    }

    /**
     * The sidebar before a site arranges it, for a user who may see every link.
     *
     * @return list<Item|Group>
     *
     * @internal
     */
    public function defaultMenu(): array
    {
        return $this->inDefaultOrder($this->translatedItems($this->items));
    }

    /**
     * The sections added, by key, with their labels in the admin's language.
     *
     * @return array<string, array{key: string, label: string, order: int, icon: string|null}>
     *
     * @internal
     */
    public function groups(): array
    {
        return array_map(fn (array $group): array => ['label' => $this->translated($group['label'])] + $group, $this->groups);
    }

    /**
     * Items the current user may see, in the order the sidebar shows them.
     *
     * @return list<Item>
     */
    public function items(): array
    {
        return $this->flat($this->menu());
    }

    /**
     * @param  list<Item>  $items
     * @return list<Item|Group>
     */
    private function inDefaultOrder(array $items): array
    {
        $entries = [];
        $grouped = [];
        $groups = $this->groups();

        foreach ($items as $item) {
            if ($item['group'] !== null && isset($groups[$item['group']])) {
                $grouped[$item['group']][] = $item;
            } else {
                $entries[] = $item;
            }
        }

        foreach ($grouped as $key => $itemsInGroup) {
            $entries[] = $groups[$key] + ['items' => $this->sorted($itemsInGroup)];
        }

        return $this->sorted($entries);
    }

    /**
     * @param  list<Item|Group>  $menu
     * @return list<Item>
     */
    private function flat(array $menu): array
    {
        $items = [];

        foreach ($menu as $entry) {
            array_push($items, ...($entry['items'] ?? [$entry]));
        }

        return $items;
    }

    /**
     * @param  array<int, Item>  $items
     * @return list<Item>
     */
    private function translatedItems(array $items): array
    {
        return array_values(array_map(fn (array $item): array => ['label' => $this->translated($item['label'])] + $item, $items));
    }

    private function translated(string $label): string
    {
        $text = __($label);

        return is_string($text) ? $text : $label;
    }

    /**
     * @template T of array{label: string, order: int}
     *
     * @param  list<T>  $entries
     * @return list<T>
     */
    private function sorted(array $entries): array
    {
        usort($entries, fn (array $a, array $b): int => [$a['order'], $a['label']] <=> [$b['order'], $b['label']]);

        return $entries;
    }
}
