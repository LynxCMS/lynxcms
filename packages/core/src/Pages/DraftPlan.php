<?php

declare(strict_types=1);

namespace LynxCms\Core\Pages;

/**
 * What publishing a draft writes (ADR-0171): the merged values and template strings, as
 * pages.save takes them, the values both the draft and the live page changed differently, and
 * the values taken from the draft (language "*" for shared fields), whose origins follow them.
 *
 * @internal
 */
final readonly class DraftPlan
{
    /**
     * @param  array<string, mixed>  $values  pages.save "values": only what is taken from the draft
     * @param  array<string, array<string, string|null>>  $strings  pages.save "strings"
     * @param  list<array{kind: 'value'|'string', language: string, key: string, path: list<string>}>  $conflicts  language "*" for shared fields; path below the value, such as an item's subfield (ThreeWayMerge)
     * @param  list<array{language: string, field: string}>  $taken  values taken from the draft
     */
    public function __construct(
        public array $values,
        public array $strings,
        public array $conflicts,
        public array $taken,
    ) {}

    public function hasConflicts(): bool
    {
        return $this->conflicts !== [];
    }
}
