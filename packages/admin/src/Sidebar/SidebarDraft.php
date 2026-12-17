<?php

declare(strict_types=1);

namespace LynxCms\Admin\Sidebar;

/**
 * Edits to a sidebar layout before it is saved: moving links and sections, and adding and removing
 * the site's own sections. A key is a link's route, or "section:" and a section's key.
 *
 * @phpstan-import-type Entry from SidebarLayout
 *
 * @internal
 */
final class SidebarDraft
{
    private const string SECTION = 'section:';

    /** @param  list<Entry>  $entries */
    public function __construct(public private(set) array $entries) {}

    /** Puts a link or section at a position, in a section or (null) outside them. A section never goes into another. */
    public function place(string $key, int $position, ?string $section = null): void
    {
        $isSection = str_starts_with($key, self::SECTION);
        $target = $section === null ? null : $this->find(self::SECTION.$section);

        if (($isSection && $section !== null) || ($section !== null && $target === null)) {
            return;
        }

        $moved = $isSection ? $this->takeSection($key) : $this->takeLink($key);

        if ($moved === null) {
            return;
        }

        if ($section === null) {
            array_splice($this->entries, max(0, $position), 0, [$moved]);

            return;
        }

        foreach ($this->entries as $index => $entry) {
            if (isset($entry['group'], $moved['item']) && $entry['group'] === $section) {
                array_splice($entry['items'], max(0, $position), 0, [$moved['item']]);
                $this->entries[$index] = $entry;
            }
        }
    }

    /** Moves a link or section one place up (-1) or down (1) among its neighbors. */
    public function step(string $key, int $by): void
    {
        $outside = $this->find($key);

        if ($outside !== null) {
            $this->place($key, min(max(0, $outside + $by), count($this->entries) - 1));

            return;
        }

        foreach ($this->entries as $entry) {
            $position = isset($entry['group']) ? array_search($key, $entry['items'], true) : false;

            if (isset($entry['group']) && $position !== false) {
                $this->place($key, min(max(0, $position + $by), count($entry['items']) - 1), $entry['group']);

                return;
            }
        }
    }

    /** Adds a section at the end. */
    public function add(string $group, string $label): void
    {
        $this->entries[] = ['group' => $group, 'label' => $label, 'items' => []];
    }

    /** Removes a section; SidebarLayout::place() then gives its links their default places. */
    public function remove(string $group): void
    {
        $this->takeSection(self::SECTION.$group);
    }

    /** @return int|null the place of a link or section outside sections */
    private function find(string $key): ?int
    {
        return array_find_key($this->entries, fn (array $entry): bool => ($entry['item'] ?? self::SECTION.$entry['group']) === $key);
    }

    /** @return Entry|null */
    private function takeSection(string $key): ?array
    {
        $index = $this->find($key);

        return $index === null ? null : array_splice($this->entries, $index, 1)[0];
    }

    /** @return array{item: string}|null */
    private function takeLink(string $route): ?array
    {
        if ($this->find($route) !== null) {
            $this->takeSection($route);

            return ['item' => $route];
        }

        foreach ($this->entries as $index => $entry) {
            if (isset($entry['group']) && in_array($route, $entry['items'], true)) {
                $entry['items'] = array_values(array_diff($entry['items'], [$route]));
                $this->entries[$index] = $entry;

                return ['item' => $route];
            }
        }

        return null;
    }
}
