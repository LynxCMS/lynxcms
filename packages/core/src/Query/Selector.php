<?php

declare(strict_types=1);

namespace LynxCms\Core\Query;

use LynxCms\Core\Support\Value;
use Stringable;

/**
 * Puts values into a selector so each stays one value (ADR-0159). Text from a visitor, an API
 * or a model can then never add terms of its own, such as include=unpublished:
 *
 *   lynx()->pages->find(Selector::bind('template=post, title%=?, limit=30', [$words]));
 *   Selector::bind('template=:template, tags=:tags', ['template' => 'post', 'tags' => ['news', 'events']]);
 *   lynx()->pages->find('template=post, title%='.Selector::sanitize($request->string('q')));
 *
 * A placeholder is a whole value: "?" for the next positional value, ":name" for a named one. An
 * array becomes alternatives (a|b). A "?" or ":" inside quotes or inside a longer value, such as
 * 10:30, stays text.
 *
 * @api
 */
final class Selector
{
    /** What may come before a placeholder: an operator's last character, or an alternative's |. */
    private const string BEFORE = '=<>|';

    /** What may come after one: the end of the clause, the next alternative or the end of a group. */
    private const string AFTER = ',|)';

    /**
     * The selector with each placeholder replaced by its quoted value.
     *
     * @param  array<array-key, mixed>  $values  a list for ?, keys for :name
     *
     * @throws SelectorException when the placeholders and the values don't match
     */
    public static function bind(string $selector, array $values): string
    {
        $positional = array_values(array_filter($values, is_int(...), ARRAY_FILTER_USE_KEY));
        $named = array_filter($values, is_string(...), ARRAY_FILTER_USE_KEY);
        $used = [];
        $next = 0;
        $out = '';

        foreach (self::tokens($selector) as [$text, $isPlaceholder]) {
            if (! $isPlaceholder) {
                $out .= $text;
            } elseif ($text === '?') {
                $out .= self::value(array_key_exists($next, $positional) ? $positional[$next] : self::fail('count'), $text);
                $next++;
            } else {
                $name = substr($text, 1);
                $out .= self::value(array_key_exists($name, $named) ? $named[$name] : self::fail('missing', $name), $text);
                $used[$name] = true;
            }
        }

        if ($next !== count($positional)) {
            self::fail('count');
        }

        $unused = array_diff(array_keys($named), array_keys($used));

        return $unused === [] ? $out : self::fail('unused', reset($unused));
    }

    /**
     * A value made safe to write into a selector: wrapped in double quotes, with its quotes and
     * backslashes escaped, so commas, pipes and quotes in it stay text. A list becomes quoted
     * alternatives ("a"|"b"). The quotes are part of what it returns, so write it in as it is:
     * 'title%='.Selector::sanitize($request->string('q')).
     *
     * @param  string|int|float|bool|Stringable|list<string|int|float|bool|Stringable>  $value
     *
     * @throws SelectorException for an empty list, or a list holding something other than text or numbers
     */
    public static function sanitize(string|int|float|bool|Stringable|array $value): string
    {
        return self::value($value, '');
    }

    /**
     * The selector cut into text and placeholders, in order.
     *
     * @return list<array{string, bool}>
     */
    private static function tokens(string $selector): array
    {
        $tokens = [];
        $quote = null;
        $length = strlen($selector);
        $plain = '';

        for ($i = 0; $i < $length; $i++) {
            $char = $selector[$i];
            $placeholder = $quote === null ? self::placeholderAt($selector, $i) : null;

            if ($placeholder !== null) {
                $tokens[] = [$plain, false];
                $tokens[] = [$placeholder, true];
                $plain = '';
                $i += strlen($placeholder) - 1;

                continue;
            }

            if ($quote !== null && $char === '\\' && $i + 1 < $length) {
                $plain .= $char.$selector[++$i];

                continue;
            }

            $quote = match (true) {
                $quote === null && ($char === '"' || $char === "'") => $char,
                $quote === $char => null,
                default => $quote,
            };
            $plain .= $char;
        }

        $tokens[] = [$plain, false];

        return $tokens;
    }

    /** The placeholder that starts at $i, when it is a whole value. */
    private static function placeholderAt(string $selector, int $i): ?string
    {
        if (preg_match('/\G(?:\?|:[a-z_][a-z0-9_]*)/i', $selector, $m, 0, $i) !== 1) {
            return null;
        }

        $before = rtrim(substr($selector, 0, $i));
        $after = ltrim(substr($selector, $i + strlen($m[0])));
        $isValueStart = $before !== '' && str_contains(self::BEFORE, $before[-1]);
        $isValueEnd = $after === '' || str_contains(self::AFTER, $after[0]);

        return $isValueStart && $isValueEnd ? $m[0] : null;
    }

    /** A bound value as selector text: one quoted value, or quoted alternatives for a list. */
    private static function value(mixed $value, string $placeholder): string
    {
        if (! is_array($value)) {
            return self::quoted(self::text($value, $placeholder));
        }

        if ($value === []) {
            self::fail('empty', $placeholder);
        }

        return implode('|', array_map(fn (mixed $item): string => self::quoted(self::text($item, $placeholder)), $value));
    }

    private static function text(mixed $value, string $placeholder): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value), $value instanceof Stringable => (string) $value,
            is_bool($value) => $value ? '1' : '0',
            default => self::fail('type', $placeholder),
        };
    }

    private static function quoted(string $text): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $text).'"';
    }

    /** Refuses the call; a value given to sanitize() has no placeholder, so its messages name none. */
    private static function fail(string $reason, string $placeholder = ''): never
    {
        $group = $placeholder === '' && in_array($reason, ['empty', 'type'], true) ? 'sanitize' : 'bind';

        throw new SelectorException(Value::string(__("lynx::selectors.{$group}.{$reason}", ['placeholder' => $placeholder])));
    }
}
