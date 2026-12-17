<?php

declare(strict_types=1);

namespace LynxCms\Admin\Sidebar;

use LynxCms\Admin\Navigation;
use LynxCms\Core\Models\Setting;
use LynxCms\Core\Support\Value;

/**
 * The order, sections and hidden links a site chose for the admin's sidebar (ADR-0169), over what
 * Navigation registers. Links are named by their route. A link the layout does not name, such as
 * one of a module installed later, goes to the end of its own section, or after the last link
 * outside sections. A name nothing has is skipped.
 *
 * @phpstan-import-type Item from Navigation
 * @phpstan-import-type Group from Navigation
 *
 * @phpstan-type GroupInfo array{key: string, label: string, order: int, icon: string|null}
 * @phpstan-type Section array{group: string, label: string|null, items: list<string>}
 * @phpstan-type Entry array{item: string}|Section
 *
 * @internal
 */
final readonly class SidebarLayout
{
    public const string SETTING = 'admin.sidebar';

    /** The screen that arranges the sidebar, which always keeps its link. */
    public const string ROUTE = 'lynx.admin.sidebar';

    /** The icon of a section the site added. */
    private const string SECTION_ICON = 'folder';

    /**
     * @param  list<Entry>  $entries
     * @param  list<string>  $hidden  routes
     */
    public function __construct(public array $entries, public array $hidden = []) {}

    /** The saved layout, or null while the site keeps the default one. */
    public static function saved(): ?self
    {
        $stored = json_decode((string) Setting::read(self::SETTING), true);

        return is_array($stored) ? self::fromArray(Value::list($stored['entries'] ?? []), Value::list($stored['hidden'] ?? [])) : null;
    }

    /**
     * @param  list<mixed>  $entries
     * @param  list<mixed>  $hidden
     */
    public static function fromArray(array $entries, array $hidden = []): self
    {
        $read = [];

        foreach ($entries as $entry) {
            $entry = Value::map($entry);

            if (isset($entry['item'])) {
                $read[] = ['item' => Value::string($entry['item'])];
            } elseif (isset($entry['group'])) {
                $read[] = ['group' => Value::string($entry['group']), 'label' => Value::nullableString($entry['label'] ?? null), 'items' => Value::strings($entry['items'] ?? [])];
            }
        }

        return new self($read, Value::strings($hidden));
    }

    /**
     * The layout of entries already in order, such as Navigation's own.
     *
     * @param  list<Item|Group>  $menu
     * @param  list<string>  $hidden
     */
    public static function of(array $menu, array $hidden = []): self
    {
        return new self(array_map(fn (array $entry): array => isset($entry['items'])
            ? ['group' => $entry['key'], 'label' => $entry['label'], 'items' => array_column($entry['items'], 'route')]
            : ['item' => $entry['route']], $menu), $hidden);
    }

    /** @return array{entries: list<Entry>, hidden: list<string>} */
    public function toArray(): array
    {
        return ['entries' => $this->entries, 'hidden' => $this->hidden];
    }

    /**
     * What the sidebar shows: the links given, without the hidden ones, and the sections with any.
     *
     * @param  list<Item>  $items
     * @param  array<string, GroupInfo>  $groups
     * @return list<Item|Group>
     */
    public function arrange(array $items, array $groups): array
    {
        $shown = array_values(array_filter($items, fn (array $item): bool => $item['route'] === self::ROUTE || ! in_array($item['route'], $this->hidden, true)));

        return array_values(array_filter($this->place($shown, $groups), fn (array $entry): bool => ($entry['items'] ?? null) !== []));
    }

    /**
     * Every link given in its place, hidden ones too, and every section, empty ones too.
     *
     * @param  list<Item>  $items
     * @param  array<string, GroupInfo>  $groups
     * @return list<Item|Group>
     */
    public function place(array $items, array $groups): array
    {
        $left = array_column($items, null, 'route');
        $order = [];
        $sections = [];

        foreach ($this->entries as $entry) {
            if (isset($entry['item'])) {
                $order = [...$order, ...$this->take($left, [$entry['item']])];

                continue;
            }

            $info = $groups[$entry['group']] ?? $this->added($entry);

            if ($info !== null) {
                $order[] = $entry['group'];
                $sections[$entry['group']] = $info + ['items' => $this->take($left, $entry['items'])];
            }
        }

        return $this->withUnnamed($order, $sections, array_values($left), $groups);
    }

    /**
     * Takes the links with these routes, in the order of the routes.
     *
     * @param  array<string, Item>  $left
     * @param  list<string>  $routes
     * @return list<Item>
     */
    private function take(array &$left, array $routes): array
    {
        $taken = [];

        foreach ($routes as $route) {
            if (isset($left[$route])) {
                $taken[] = $left[$route];
                unset($left[$route]);
            }
        }

        return $taken;
    }

    /**
     * @param  Section  $entry
     * @return GroupInfo|null a section the site added, which only the layout knows
     */
    private function added(array $entry): ?array
    {
        return $entry['label'] === null || $entry['label'] === '' ? null : ['key' => $entry['group'], 'label' => $entry['label'], 'order' => 0, 'icon' => self::SECTION_ICON];
    }

    /**
     * Adds the links and sections the layout does not name.
     *
     * @param  list<Item|string>  $order  a link, or the key of a section
     * @param  array<string, Group>  $sections
     * @param  list<Item>  $unnamed
     * @param  array<string, GroupInfo>  $groups
     * @return list<Item|Group>
     */
    private function withUnnamed(array $order, array $sections, array $unnamed, array $groups): array
    {
        foreach (array_diff_key($groups, $sections) as $key => $info) {
            $order[] = $key;
            $sections[$key] = $info + ['items' => []];
        }

        usort($unnamed, fn (array $a, array $b): int => [$a['order'], $a['label']] <=> [$b['order'], $b['label']]);
        $loose = [];

        foreach ($unnamed as $item) {
            if ($item['group'] !== null && isset($sections[$item['group']])) {
                $sections[$item['group']]['items'][] = $item;
            } else {
                $loose[] = $item;
            }
        }

        $links = array_keys(array_filter($order, is_array(...)));
        array_splice($order, $links === [] ? 0 : max($links) + 1, 0, $loose);

        return array_map(fn (array|string $entry): array => is_string($entry) ? $sections[$entry] : $entry, $order);
    }
}
