<?php

declare(strict_types=1);

use LynxCms\Core\Pages\ThreeWayMerge;

/** An item as repeaters and matrices store it (ADR-0044). */
function mergeItem(string $key, string $heading, bool $enabled = true): array
{
    return ['key' => $key, 'type' => 'text', 'enabled' => $enabled, 'depth' => 0, 'values' => ['heading' => ['en' => $heading]]];
}

/** @param list<array<string, mixed>> $items */
function mergeKeys(array $items): array
{
    return array_map(fn (array $item): string => $item['key'], $items);
}

it('takes what only one side changed', function (): void {
    expect(ThreeWayMerge::merge(1, 1, 2)['value'])->toBe(2)
        ->and(ThreeWayMerge::merge(1, 3, 1)['value'])->toBe(3)
        ->and(ThreeWayMerge::merge(1, 4, 4))->toBe(['value' => 4, 'conflicts' => []]);
});

it('reports a value both changed differently, keeping theirs unless mine is preferred', function (): void {
    expect(ThreeWayMerge::merge(1, 2, 3))->toBe(['value' => 2, 'conflicts' => [[]]])
        ->and(ThreeWayMerge::merge(1, 2, 3, ThreeWayMerge::MINE)['value'])->toBe(3);
});

it('merges maps key by key, such as the languages of a text', function (): void {
    $merged = ThreeWayMerge::merge(['en' => 'A', 'pt' => 'B'], ['en' => 'A', 'pt' => 'B2'], ['en' => 'A2', 'pt' => 'B']);

    expect($merged)->toBe(['value' => ['en' => 'A2', 'pt' => 'B2'], 'conflicts' => []]);
});

it('merges edits to different items', function (): void {
    $base = [mergeItem('a', 'One'), mergeItem('b', 'Two')];
    $merged = ThreeWayMerge::merge($base, [mergeItem('a', 'One'), mergeItem('b', 'Two fixed')], [mergeItem('a', 'One new'), mergeItem('b', 'Two')]);

    expect($merged['conflicts'])->toBe([])
        ->and($merged['value'])->toBe([mergeItem('a', 'One new'), mergeItem('b', 'Two fixed')]);
});

it('names the item and subfield both changed', function (): void {
    $base = [mergeItem('a', 'One')];

    expect(ThreeWayMerge::merge($base, [mergeItem('a', 'Theirs')], [mergeItem('a', 'Mine')])['conflicts'])
        ->toBe([['item:a', 'values', 'heading', 'en']]);
});

it('keeps the order one side changed while the other edits an item', function (): void {
    $base = [mergeItem('a', 'One'), mergeItem('b', 'Two'), mergeItem('c', 'Three')];
    $merged = ThreeWayMerge::merge($base, array_reverse($base), [mergeItem('a', 'One new'), mergeItem('b', 'Two'), mergeItem('c', 'Three')]);

    expect($merged['conflicts'])->toBe([])
        ->and(mergeKeys($merged['value']))->toBe(['c', 'b', 'a'])
        ->and($merged['value'][2]['values']['heading']['en'])->toBe('One new');
});

it('reports two different new orders', function (): void {
    $base = [mergeItem('a', 'One'), mergeItem('b', 'Two'), mergeItem('c', 'Three')];
    $merged = ThreeWayMerge::merge($base, [$base[1], $base[0], $base[2]], [$base[0], $base[2], $base[1]]);

    expect($merged['conflicts'])->toBe([['order']])
        ->and(mergeKeys($merged['value']))->toBe(['b', 'a', 'c']);
});

it('adds the items each side added, after the item before them on that side', function (): void {
    $base = [mergeItem('a', 'One'), mergeItem('b', 'Two')];
    $merged = ThreeWayMerge::merge($base, [$base[0], mergeItem('t', 'Theirs'), $base[1]], [$base[0], $base[1], mergeItem('m', 'Mine')]);

    expect($merged['conflicts'])->toBe([])
        ->and(mergeKeys($merged['value']))->toBe(['a', 't', 'b', 'm']);
});

it('removes an item one side removed and the other left alone', function (): void {
    $base = [mergeItem('a', 'One'), mergeItem('b', 'Two')];

    expect(mergeKeys(ThreeWayMerge::merge($base, [$base[0]], [mergeItem('a', 'One new'), $base[1]])['value']))->toBe(['a'])
        ->and(ThreeWayMerge::merge($base, [$base[0]], [mergeItem('a', 'One new'), $base[1]])['value'][0]['values']['heading']['en'])->toBe('One new');
});

it('reports an item one side removed and the other changed', function (): void {
    $base = [mergeItem('a', 'One'), mergeItem('b', 'Two')];
    $merged = ThreeWayMerge::merge($base, [$base[0]], [$base[0], mergeItem('b', 'Two changed')]);

    expect($merged['conflicts'])->toBe([['item:b']])
        ->and(mergeKeys($merged['value']))->toBe(['a'])
        ->and(mergeKeys(ThreeWayMerge::merge($base, [$base[0]], [$base[0], mergeItem('b', 'Two changed')], ThreeWayMerge::MINE)['value']))->toBe(['a', 'b']);
});

it('merges into an empty list', function (): void {
    $merged = ThreeWayMerge::merge(null, [mergeItem('t', 'Theirs')], [mergeItem('m', 'Mine')]);

    expect($merged['conflicts'])->toBe([])
        ->and(mergeKeys($merged['value']))->toBe(['t', 'm']);
});
