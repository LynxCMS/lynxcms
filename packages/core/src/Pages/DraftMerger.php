<?php

declare(strict_types=1);

namespace LynxCms\Core\Pages;

use Illuminate\Support\Facades\DB;
use LynxCms\Core\Strings\PageStringEdits;
use LynxCms\Core\Support\Tables;
use LynxCms\Core\Support\Value;

/**
 * Plans a draft's publish (ADR-0171): a three-way merge of the draft's starting point, the live
 * page and the draft, per value and language and per template string and language. What only
 * the draft changed is taken, what only the live page changed stays, and what both changed
 * differently is a conflict, taken from the draft only when asked to overwrite.
 *
 * @internal
 */
final readonly class DraftMerger
{
    public function __construct(private Revisions $revisions, private PageStringEdits $strings) {}

    public function plan(Page $page, Page $draft, bool $overwrite = false): DraftPlan
    {
        $base = $this->base((int) $draft->id, (int) $page->id);
        $live = ['values' => $this->normal($page->valuesByLanguage()), 'strings' => $this->strings->snapshot((int) $page->id)];
        $next = ['values' => $this->normal($draft->valuesByLanguage()), 'strings' => $this->strings->snapshot((int) $draft->id)];
        [$values, $valueConflicts, $taken] = $this->merge($base['values'] ?? null, $live['values'], $next['values'], $overwrite);
        [$strings, $stringConflicts] = $this->merge($base['strings'] ?? null, $live['strings'], $next['strings'], $overwrite);
        $input = $this->revisions->saveInput($page, $values);
        $taken = array_values(array_filter($taken, fn (array $t): bool => array_key_exists($t[1], $input)));

        return new DraftPlan(
            $this->changedInput($input, $taken),
            $this->strings->replacement((int) $page->id, array_map(fn (array $texts): array => array_map(Value::string(...), $texts), $strings)),
            [...$this->conflicts('value', array_filter($valueConflicts, fn (array $c): bool => array_key_exists($c[1], $input))), ...$this->conflicts('string', $stringConflicts)],
            array_map(fn (array $t): array => ['language' => $t[0], 'field' => $t[1]], $taken),
        );
    }

    /**
     * The live page's values and strings for the given conflicts, as pages.save_draft takes them,
     * so the draft can keep what the live page has (ADR-0171).
     *
     * @param  list<array{kind: 'value'|'string', language: string, key: string}>  $conflicts
     * @return array{values: array<string, mixed>, strings: array<string, array<string, string|null>>}
     */
    public function liveValues(Page $page, array $conflicts): array
    {
        $input = $this->revisions->saveInput($page, $this->normal($page->valuesByLanguage()));
        $strings = $this->strings->snapshot((int) $page->id);
        $values = $this->changedInput($input, array_values(array_filter(array_map(fn (array $c): ?array => $c['kind'] === 'value' && array_key_exists($c['key'], $input) ? [$c['language'], $c['key']] : null, $conflicts))));
        $texts = [];

        foreach ($conflicts as $conflict) {
            if ($conflict['kind'] === 'string') {
                $texts[$conflict['language']][$conflict['key']] = $strings[$conflict['language']][$conflict['key']] ?? null;
            }
        }

        return ['values' => $values, 'strings' => $texts];
    }

    /**
     * Only the values taken from the draft, so values the live page keeps are not written again and
     * keep their origins (ADR-0099).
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

        return $revision === null ? null : ['values' => $this->normal($revision['values']), 'strings' => $revision['strings']];
    }

    /**
     * Without a starting point the draft replaces everything, as it did before ADR-0171.
     *
     * @param  array<string, array<string, mixed>>|null  $base
     * @param  array<string, array<string, mixed>>  $live
     * @param  array<string, array<string, mixed>>  $draft
     * @return array{0: array<string, array<string, mixed>>, 1: list<array{0: string, 1: string}>, 2: list<array{0: string, 1: string}>} merged, conflicts, taken
     */
    private function merge(?array $base, array $live, array $draft, bool $overwrite): array
    {
        if ($base === null) {
            return [$this->withoutNulls($draft), [], $this->keys($draft)];
        }

        [$merged, $conflicts, $taken] = [$live, [], []];

        foreach ($this->keys($base, $live, $draft) as [$language, $key]) {
            $value = $draft[$language][$key] ?? null;
            $outcome = $this->outcome($base[$language][$key] ?? null, $live[$language][$key] ?? null, $value, $overwrite);

            if ($outcome === 'conflict') {
                $conflicts[] = [$language, $key];
            } elseif ($outcome === 'take') {
                $merged[$language][$key] = $value;
                $taken[] = [$language, $key];
            }
        }

        return [$this->withoutNulls($merged), $conflicts, $taken];
    }

    /**
     * What happens to one value: the live page keeps it when the draft did not change it or holds the
     * same, the draft's is taken when only the draft changed it, and otherwise the two conflict.
     *
     * @return 'keep'|'take'|'conflict'
     */
    private function outcome(mixed $before, mixed $current, mixed $value, bool $overwrite): string
    {
        if ($value === $before || $value === $current) {
            return 'keep';
        }

        return $current === $before || $overwrite ? 'take' : 'conflict';
    }

    /**
     * Every language and key any of the three holds.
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
    private function normal(array $values): array
    {
        $normal = [];

        foreach (Value::map(json_decode(json_encode($values, JSON_THROW_ON_ERROR), true)) as $language => $fields) {
            $normal[(string) $language] = Value::map($fields);
        }

        return $normal;
    }

    /**
     * @param  'value'|'string'  $kind
     * @param  array<array-key, array{0: string, 1: string}>  $conflicts
     * @return list<array{kind: 'value'|'string', language: string, key: string}>
     */
    private function conflicts(string $kind, array $conflicts): array
    {
        return array_values(array_map(fn (array $c): array => ['kind' => $kind, 'language' => $c[0], 'key' => $c[1]], $conflicts));
    }
}
