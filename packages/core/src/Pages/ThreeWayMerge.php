<?php

declare(strict_types=1);

namespace LynxCms\Core\Pages;

/**
 * A three-way merge of one stored value (ADR-0171): where both sides started (base), one side's
 * value now (theirs) and the other's (mine). What only one side changed is taken. Maps merge key
 * by key, and item lists (repeaters and matrices, ADR-0044) item by item by their stable key,
 * with additions, removals and order, so two people editing different items do not conflict.
 * Anything else both changed differently is a conflict, kept as theirs unless mine is preferred.
 *
 * @internal
 */
final class ThreeWayMerge
{
    public const string MINE = 'mine';

    public const string THEIRS = 'theirs';

    /** Item segments of a conflict path start with this, followed by the item's key. */
    public const string ITEM = 'item:';

    /** @var list<list<string>> */
    private array $conflicts = [];

    private function __construct(private readonly ?string $prefer) {}

    /**
     * @param  self::MINE|self::THEIRS|null  $prefer  which side a conflict takes; null keeps theirs and reports it
     * @return array{value: mixed, conflicts: list<list<string>>} conflicts as paths below the value
     */
    public static function merge(mixed $base, mixed $theirs, mixed $mine, ?string $prefer = null): array
    {
        $merge = new self($prefer);

        return ['value' => $merge->value($base, $theirs, $mine, []), 'conflicts' => $merge->conflicts];
    }

    /** @param list<string> $path */
    private function value(mixed $base, mixed $theirs, mixed $mine, array $path): mixed
    {
        if ($mine === $base || $mine === $theirs) {
            return $theirs;
        }

        if ($theirs === $base) {
            return $mine;
        }

        if ($this->isItems($theirs) && $this->isItems($mine) && ($base === null || $this->isItems($base))) {
            return $this->items($this->byKey($base), $this->byKey($theirs), $this->byKey($mine), $path);
        }

        if ($this->isMap($theirs) && $this->isMap($mine) && ($base === null || $this->isMap($base))) {
            return $this->map($this->asMap($base), $this->asMap($theirs), $this->asMap($mine), $path);
        }

        return $this->conflict($path, $theirs, $mine);
    }

    /**
     * @param  list<string>  $path
     */
    private function conflict(array $path, mixed $theirs, mixed $mine): mixed
    {
        $this->conflicts[] = $path;

        return $this->prefer === self::MINE ? $mine : $theirs;
    }

    /**
     * @param  array<array-key, mixed>  $base
     * @param  array<array-key, mixed>  $theirs
     * @param  array<array-key, mixed>  $mine
     * @param  list<string>  $path
     * @return array<array-key, mixed>
     */
    private function map(array $base, array $theirs, array $mine, array $path): array
    {
        $merged = $theirs;

        foreach (array_keys($base + $theirs + $mine) as $key) {
            $value = $this->value($base[$key] ?? null, $theirs[$key] ?? null, $mine[$key] ?? null, [...$path, (string) $key]);

            if ($value !== null || array_key_exists($key, $theirs) || array_key_exists($key, $mine)) {
                $merged[$key] = $value;
            }
        }

        return $merged;
    }

    /**
     * Each item merges on its own; an item one side removed and the other changed is a conflict.
     *
     * @param  array<string, array<array-key, mixed>>  $base
     * @param  array<string, array<array-key, mixed>>  $theirs
     * @param  array<string, array<array-key, mixed>>  $mine
     * @param  list<string>  $path
     * @return list<mixed>
     */
    private function items(array $base, array $theirs, array $mine, array $path): array
    {
        $kept = [];

        foreach (array_keys($base + $theirs + $mine) as $key) {
            $item = $this->value($base[$key] ?? null, $theirs[$key] ?? null, $mine[$key] ?? null, [...$path, self::ITEM.$key]);

            if ($item !== null) {
                $kept[(string) $key] = $item;
            }
        }

        $order = $this->order(array_keys($base), array_keys($theirs), array_keys($mine), $path);

        return array_values(array_map(fn (string $key): mixed => $kept[$key], array_values(array_filter($order, fn (string $key): bool => isset($kept[$key])))));
    }

    /**
     * The order of the side that moved items, or theirs; items only the other side has go after
     * the item before them there. Both moving items differently is a conflict.
     *
     * @param  list<array-key>  $base
     * @param  list<array-key>  $theirs
     * @param  list<array-key>  $mine
     * @param  list<string>  $path
     * @return list<string>
     */
    private function order(array $base, array $theirs, array $mine, array $path): array
    {
        [$base, $theirs, $mine] = [array_map(strval(...), $base), array_map(strval(...), $theirs), array_map(strval(...), $mine)];
        $isMineMoved = $this->common($mine, $base) !== $this->common($base, $mine);
        $isTheirsMoved = $this->common($theirs, $base) !== $this->common($base, $theirs);

        if ($isMineMoved && $isTheirsMoved && $this->common($mine, $theirs) !== $this->common($theirs, $mine)) {
            $this->conflicts[] = [...$path, 'order'];
            $isMineMoved = $this->prefer === self::MINE;
        }

        [$lead, $other] = $isMineMoved ? [$mine, $theirs] : [$theirs, $mine];

        return $this->interleave($lead, $other);
    }

    /**
     * Adds the keys only $other has: after the key before them there, else before the key after
     * them, else at the end.
     *
     * @param  list<string>  $lead
     * @param  list<string>  $other
     * @return list<string>
     */
    private function interleave(array $lead, array $other): array
    {
        $sequence = $lead;

        foreach ($other as $index => $key) {
            if (! in_array($key, $sequence, true)) {
                array_splice($sequence, $this->position($sequence, $other, $index), 0, [$key]);
            }
        }

        return $sequence;
    }

    /**
     * @param  list<string>  $sequence
     * @param  list<string>  $other
     */
    private function position(array $sequence, array $other, int $index): int
    {
        $before = array_values(array_filter(array_slice($other, 0, $index), fn (string $key): bool => in_array($key, $sequence, true)));

        if ($before !== []) {
            return (int) array_search(end($before), $sequence, true) + 1;
        }

        $after = array_values(array_filter(array_slice($other, $index + 1), fn (string $key): bool => in_array($key, $sequence, true)));

        return $after === [] ? count($sequence) : (int) array_search($after[0], $sequence, true);
    }

    /**
     * The keys of $sequence that $other also has, in $sequence's order.
     *
     * @param  list<string>  $sequence
     * @param  list<string>  $other
     * @return list<string>
     */
    private function common(array $sequence, array $other): array
    {
        return array_values(array_intersect($sequence, $other));
    }

    /** A list of items that each carry a stable key (ADR-0044). */
    private function isItems(mixed $value): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }

        return array_all($value, fn ($item): bool => ! (! is_array($item) || ! is_string($item['key'] ?? null) || $item['key'] === ''));
    }

    private function isMap(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }

    /**
     * @return array<string, array<array-key, mixed>>
     */
    private function byKey(mixed $value): array
    {
        $items = [];

        foreach (is_array($value) ? $value : [] as $item) {
            if (is_array($item) && is_string($item['key'] ?? null)) {
                $items[$item['key']] = $item;
            }
        }

        return $items;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function asMap(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
