<?php

declare(strict_types=1);

namespace LynxCms\Core\Pages;

use LynxCms\Core\Fields\FieldRegistry;
use LynxCms\Core\Languages\LanguageRegistry;
use LynxCms\Core\Support\Value;
use LynxCms\Core\Templates\TemplateRegistry;

/**
 * Names a draft conflict (ADR-0171): the field or text, the item and subfield inside a repeater
 * or matrix, and the language, such as "sections › hero 1 › heading (en)". Readable names use
 * labels and language names, for the admin.
 *
 * @internal
 */
final readonly class DraftConflictNames
{
    public function __construct(private TemplateRegistry $templates, private FieldRegistry $fields, private LanguageRegistry $languages) {}

    /**
     * @param  array{kind: 'value'|'string', language: string, key: string, path: list<string>}  $conflict
     */
    public function describe(Page $page, Page $draft, array $conflict, bool $isReadable = false): string
    {
        $isValue = $conflict['kind'] === 'value';
        $parts = [$isValue && $isReadable ? ($this->templates->fields($page->templateId)->get($conflict['key'])?->label() ?? $conflict['key']) : $conflict['key']];
        $language = $conflict['language'];
        $values = $isValue ? array_map(fn (Page $p): mixed => DraftMerger::normal($p->valuesByLanguage())[$language][$conflict['key']] ?? null, [$page, $draft]) : [];

        foreach ($conflict['path'] as $index => $segment) {
            [$part, $values, $language] = $this->segment($segment, $values, $language, $index === count($conflict['path']) - 1, $isReadable);
            $parts = $part === null ? $parts : [...$parts, $part];
        }

        return implode(' › ', $parts).($language === '*' ? '' : ' ('.($isReadable ? $this->languages->get($language)->displayName() : $language).')');
    }

    /**
     * @param  list<mixed>  $values  the value at this point, on the live page then in the draft
     * @return array{0: string|null, 1: list<mixed>, 2: string}
     */
    private function segment(string $segment, array $values, string $language, bool $isLast, bool $isReadable): array
    {
        if (str_starts_with($segment, ThreeWayMerge::ITEM)) {
            return $this->item(substr($segment, strlen(ThreeWayMerge::ITEM)), $values, $language, $isReadable);
        }

        $next = array_map(fn (mixed $value): mixed => is_array($value) ? $value[$segment] ?? null : null, $values);

        return match (true) {
            $segment === 'values' => [null, $next, $language],
            $segment === 'order' => [$isReadable ? ucfirst(Value::string(__('lynx::validation.draft.order'))) : Value::string(__('lynx::validation.draft.order')), $values, $language],
            $isLast && $this->languages->find($segment) !== null => [null, $next, $segment],
            default => [$isReadable ? ($this->fields->find($segment)?->labels()->forField($segment) ?? $segment) : $segment, $next, $language],
        };
    }

    /**
     * An item by its type and position, on the live page or else in the draft.
     *
     * @param  list<mixed>  $values
     * @return array{0: string, 1: list<mixed>, 2: string}
     */
    private function item(string $key, array $values, string $language, bool $isReadable): array
    {
        foreach ($values as $list) {
            foreach (is_array($list) ? array_values($list) : [] as $position => $item) {
                if (is_array($item) && ($item['key'] ?? null) === $key) {
                    $type = Value::string($item['type'] ?? null, 'item');

                    return [($isReadable ? ucfirst(str_replace(['-', '_'], ' ', $type)) : $type).' '.($position + 1), array_map(fn (mixed $list): mixed => $this->find($list, $key), $values), $language];
                }
            }
        }

        return [$key, [null, null], $language];
    }

    private function find(mixed $list, string $key): mixed
    {
        foreach (is_array($list) ? $list : [] as $item) {
            if (is_array($item) && ($item['key'] ?? null) === $key) {
                return $item;
            }
        }

        return null;
    }
}
