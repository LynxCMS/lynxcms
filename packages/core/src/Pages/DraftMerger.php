<?php

declare(strict_types=1);

namespace LynxCms\Core\Pages;

use Illuminate\Support\Facades\DB;
use LynxCms\Core\Strings\PageStringEdits;
use LynxCms\Core\Support\Tables;
use LynxCms\Core\Support\Value;

/**
 * Plans a draft's publish (ADR-0171): a three-way merge (ThreeWayMerge) of the draft's starting
 * point, the live page and the draft, per value and language and per template string and
 * language, and inside repeaters and matrices item by item. What only the draft changed is taken,
 * what only the live page changed stays, and what both changed differently is a conflict.
 *
 * @internal
 */
final readonly class DraftMerger
{
    public function __construct(private Revisions $revisions, private PageStringEdits $strings) {}

    /** With $overwrite, conflicts take the draft's value and none are reported. */
    public function plan(Page $page, Page $draft, bool $overwrite = false): DraftPlan
    {
        $merged = $this->merged($page, $draft, $overwrite ? ThreeWayMerge::MINE : null);
        $input = $this->revisions->saveInput($page, $merged['values']);
        $taken = array_values(array_filter($merged['taken'], fn (array $t): bool => array_key_exists($t[1], $input)));

        return new DraftPlan(
            $this->changedInput($input, $taken),
            $this->strings->replacement((int) $page->id, array_map(fn (array $texts): array => array_map(Value::string(...), $texts), $merged['strings'])),
            $overwrite ? [] : array_values(array_filter($merged['conflicts'], fn (array $c): bool => $c['kind'] === 'string' || array_key_exists($c['key'], $input))),
            array_map(fn (array $t): array => ['language' => $t[0], 'field' => $t[1]], $taken),
        );
    }

    /**
     * For each value and string with a conflict, the draft's merge with the live page's side
     * taken, as pages.save_draft takes them, so the draft keeps what the live page has there and
     * its own other changes (ADR-0171).
     *
     * @return array{values: array<string, mixed>, strings: array<string, array<string, string|null>>}
     */
    public function keepLive(Page $page, Page $draft): array
    {
        $merged = $this->merged($page, $draft, ThreeWayMerge::THEIRS);
        $input = $this->revisions->saveInput($page, $merged['values']);
        [$values, $strings] = [[], []];

        foreach ($merged['conflicts'] as $conflict) {
            if ($conflict['kind'] === 'string') {
                $strings[$conflict['language']][$conflict['key']] = Value::nullableString($merged['strings'][$conflict['language']][$conflict['key']] ?? null);
            } elseif (array_key_exists($conflict['key'], $input)) {
                $values[$conflict['language'].'|'.$conflict['key']] = [$conflict['language'], $conflict['key']];
            }
        }

        return ['values' => $this->changedInput($input, array_values($values)), 'strings' => $strings];
    }

    /**
     * @param  ThreeWayMerge::MINE|ThreeWayMerge::THEIRS|null  $prefer
     * @return array{values: array<string, array<string, mixed>>, strings: array<string, array<string, mixed>>, conflicts: list<array{kind: 'value'|'string', language: string, key: string, path: list<string>}>, taken: list<array{0: string, 1: string}>}
     */
    private function merged(Page $page, Page $draft, ?string $prefer): array
    {
        $base = $this->base((int) $draft->id, (int) $page->id);
        [$values, $valueConflicts, $taken] = $this->mergeMap('value', $base['values'] ?? null, self::normal($page->valuesByLanguage()), self::normal($draft->valuesByLanguage()), $prefer);
        [$strings, $stringConflicts] = $this->mergeMap('string', $base['strings'] ?? null, $this->strings->snapshot((int) $page->id), $this->strings->snapshot((int) $draft->id), $prefer);

        return ['values' => $values, 'strings' => $strings, 'conflicts' => [...$valueConflicts, ...$stringConflicts], 'taken' => $taken];
    }

    /**
     * Without a starting point the draft replaces everything, as it did before ADR-0171.
     *
     * @param  'value'|'string'  $kind
     * @param  array<string, array<string, mixed>>|null  $base
     * @param  array<string, array<string, mixed>>  $live
     * @param  array<string, array<string, mixed>>  $draft
     * @param  ThreeWayMerge::MINE|ThreeWayMerge::THEIRS|null  $prefer
     * @return array{0: array<string, array<string, mixed>>, 1: list<array{kind: 'value'|'string', language: string, key: string, path: list<string>}>, 2: list<array{0: string, 1: string}>} merged, conflicts, taken
     */
    private function mergeMap(string $kind, ?array $base, array $live, array $draft, ?string $prefer): array
    {
        if ($base === null) {
            return [$this->withoutNulls($draft), [], $this->keys($draft)];
        }

        [$merged, $conflicts, $taken] = [$live, [], []];

        foreach ($this->keys($base, $live, $draft) as [$language, $key]) {
            $result = ThreeWayMerge::merge($base[$language][$key] ?? null, $live[$language][$key] ?? null, $draft[$language][$key] ?? null, $prefer);

            $conflicts = [...$conflicts, ...array_map(fn (array $path): array => ['kind' => $kind, 'language' => $language, 'key' => $key, 'path' => $path], $result['conflicts'])];

            if ($result['value'] !== ($live[$language][$key] ?? null)) {
                $merged[$language][$key] = $result['value'];
                $taken[] = [$language, $key];
            }
        }

        return [$this->withoutNulls($merged), $conflicts, $taken];
    }

    /**
     * Only the values taken, so values the live page keeps are not written again and keep their
     * origins (ADR-0099).
     *
     * @param  array<string, mixed>  $input  pages.save "values" for every field
     * @param  list<array{0: string, 1: string}>  $taken
     * @return array<string, mixed>
     */
    private function changedInput(array $input, array $taken): array
    {
        [$shared, $translated] = [[], []];

        foreach ($taken as [$language, $field]) {
            if ($language === '*') {
                $shared[$field] = $input[$field];
            } else {
                $translated[$field][$language] = Value::array($input[$field])[$language] ?? null;
            }
        }

        return $shared + $translated;
    }

    /**
     * The draft's starting point: the row recorded when it started, or for a draft started before
     * those were recorded, the live page's newest revision from before it.
     *
     * @return array{values: array<string, array<string, mixed>>, strings: array<string, array<string, string>>|null}|null
     */
    private function base(int $draftId, int $pageId): ?array
    {
        $id = DB::table(Tables::REVISIONS)->where('page_id', $draftId)->orderBy('id')->value('id')
            ?? DB::table(Tables::REVISIONS)->where('page_id', $pageId)
                ->where('created_at', '<=', DB::table(Tables::PAGES)->where('id', $draftId)->value('created_at'))
                ->orderByDesc('id')->value('id');
        $revision = $id === null ? null : $this->revisions->find(Value::int($id));

        return $revision === null ? null : ['values' => self::normal($revision['values']), 'strings' => $revision['strings']];
    }

    /**
     * Every language and key any of the maps holds.
     *
     * @param  array<string, array<string, mixed>>  ...$maps
     * @return list<array{0: string, 1: string}>
     */
    private function keys(array ...$maps): array
    {
        $keys = [];

        foreach ($maps as $map) {
            foreach ($map as $language => $values) {
                foreach (array_keys($values) as $key) {
                    $keys[$language.'|'.$key] = [(string) $language, (string) $key];
                }
            }
        }

        return array_values($keys);
    }

    /**
     * @param  array<string, array<string, mixed>>  $map
     * @return array<string, array<string, mixed>>
     */
    private function withoutNulls(array $map): array
    {
        return array_map(fn (array $values): array => array_filter($values, fn (mixed $value): bool => $value !== null), $map);
    }

    /**
     * Values as revisions store them, so values read from the page and from a revision compare.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, array<string, mixed>>
     */
    public static function normal(array $values): array
    {
        $normal = [];

        foreach (Value::map(json_decode(json_encode($values, JSON_THROW_ON_ERROR), true)) as $language => $fields) {
            $normal[(string) $language] = Value::map($fields);
        }

        return $normal;
    }
}
