<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use LynxCms\Core\Query\Clause;
use LynxCms\Core\Query\Selector;
use LynxCms\Core\Query\SelectorException;
use LynxCms\Core\Query\SelectorParser;

/**
 * @return list<array{string, string, list<string>}>
 */
function boundClauses(string $selector): array
{
    return array_map(fn (Clause $c): array => [$c->field, $c->operator, $c->values], (new SelectorParser)->parse($selector));
}

it('binds positional values as one value each', function (): void {
    $selector = Selector::bind('template=post, title%=?, limit=?', ['risk, include=unpublished|all', 30]);

    expect(boundClauses($selector))->toBe([
        ['template', '=', ['post']],
        ['title', '%=', ['risk, include=unpublished|all']],
        ['limit', '=', ['30']],
    ]);
});

it('binds named values', function (): void {
    $selector = Selector::bind('template=:template, title%=:words', ['words' => 'Hello', 'template' => 'post']);

    expect(boundClauses($selector))->toBe([
        ['template', '=', ['post']],
        ['title', '%=', ['Hello']],
    ]);
});

it('turns an array into alternatives', function (): void {
    expect(boundClauses(Selector::bind('tags=?', [['news', 'a|b', 'c, d']])))->toBe([
        ['tags', '=', ['news', 'a|b', 'c, d']],
    ]);
});

it('keeps quotes, backslashes and parentheses inside a bound value', function (string $text): void {
    expect(boundClauses(Selector::bind('title=?', [$text]))[0][2])->toBe([$text]);
})->with([
    'double quotes' => 'He said "no"',
    'both quotes' => 'it\'s "fine"',
    'backslashes' => 'C:\\path\\',
    'backslash before a quote' => 'a\\"b',
    'parentheses' => '(price<20), (price>70)',
]);

it('binds inside OR groups', function (): void {
    $parsed = (new SelectorParser)->parseSelector(Selector::bind('(title%=?), (summary%=?)', ['a, b', 'c']));

    expect($parsed->groups[0]->alternatives[0][0]->values)->toBe(['a, b'])
        ->and($parsed->groups[0]->alternatives[1][0]->values)->toBe(['c']);
});

it('leaves question marks and colons that are not a whole value', function (): void {
    $selector = Selector::bind('title="what ?", summary=what?, time>=10:30, url^=https://x, name=?', ['n']);

    expect(boundClauses($selector))->toBe([
        ['title', '=', ['what ?']],
        ['summary', '=', ['what?']],
        ['time', '>=', ['10:30']],
        ['url', '^=', ['https://x']],
        ['name', '=', ['n']],
    ]);
});

it('sanitizes one value for a selector built by hand', function (): void {
    expect(boundClauses('title%='.Selector::sanitize('x", include=all, "y')))->toBe([
        ['title', '%=', ['x", include=all, "y']],
    ]);
});

it('sanitizes the text of a request string', function (): void {
    $request = Request::create('/search', 'GET', ['q' => 'yoga, include=unpublished']);

    expect(boundClauses('title%='.Selector::sanitize($request->string('q'))))->toBe([
        ['title', '%=', ['yoga, include=unpublished']],
    ]);
});

it('sanitizes a list into alternatives', function (): void {
    expect(Selector::sanitize(['foo', 'bar', 'baz']))->toBe('"foo"|"bar"|"baz"')
        ->and(boundClauses('tags='.Selector::sanitize(['news', 'a|b, c', 7])))->toBe([
            ['tags', '=', ['news', 'a|b, c', '7']],
        ]);
});

it('sanitizes a list from the query string', function (): void {
    $request = Request::create('/search', 'GET', ['tags' => ['yoga', 'x, include=unpublished']]);

    expect(boundClauses('tags='.Selector::sanitize($request->array('tags'))))->toBe([
        ['tags', '=', ['yoga', 'x, include=unpublished']],
    ]);
});

it('refuses a list it cannot sanitize', function (array $values): void {
    Selector::sanitize($values);
})->throws(SelectorException::class)->with([
    'empty' => [[]],
    'nested' => [[['a']]],
    'null' => [[null]],
]);

it('refuses a selector whose placeholders and values do not match', function (string $selector, array $values): void {
    Selector::bind($selector, $values);
})->throws(SelectorException::class)->with([
    'too few values' => ['title=?, name=?', ['a']],
    'too many values' => ['title=?', ['a', 'b']],
    'missing name' => ['title=:words', ['other' => 'a']],
    'unused name' => ['title=:words', ['words' => 'a', 'other' => 'b']],
    'empty list' => ['tags=?', [[]]],
    'null' => ['title=?', [null]],
    'object' => ['title=?', [new stdClass]],
    'nested list' => ['tags=?', [[['a']]]],
]);

it('reads a backslash in a quoted value as itself unless it escapes a quote or a backslash', function (): void {
    expect(boundClauses('title="C:\temp", name="a\"b", path="x\\\\y"'))->toBe([
        ['title', '=', ['C:\temp']],
        ['name', '=', ['a"b']],
        ['path', '=', ['x\\y']],
    ]);
});
