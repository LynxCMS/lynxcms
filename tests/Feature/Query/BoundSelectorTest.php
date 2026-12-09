<?php

declare(strict_types=1);

use LynxCms\Core\Pages\PageStatus;
use LynxCms\Core\Query\Selector;

/*
 * Selector::bind() (ADR-0159): text from outside the code stays one value, so it can't add terms
 * such as include=unpublished to a selector.
 */

beforeEach(function (): void {
    courseSite();
    $pages = createCourses('live', 'draft');
    $pages['draft']->setStatus(PageStatus::UNPUBLISHED)->save();
});

$names = fn (string $selector): array => lynx()->pages->find($selector)->map(fn ($page) => $page->name('default'));

it('lets text written into a selector add terms, which is why values are bound', function () use ($names): void {
    expect($names('template=course, name=draft, include=unpublished'))->toBe(['draft']);
});

it('keeps bound text one value', function () use ($names): void {
    $visitor = 'draft, include=unpublished';

    expect($names(Selector::bind('template=course, name=?', [$visitor])))->toBe([])
        ->and($names(Selector::bind('template=course, name=:name', ['name' => 'live'])))->toBe(['live']);
});

it('matches any value of a bound list, within what the selector allows', function () use ($names): void {
    expect($names(Selector::bind('template=course, name=?, sort=name', [['draft', 'live']])))->toBe(['live']);
});

it('finds a title that holds selector syntax', function () use ($names): void {
    $page = lynx()->pages->findOne('name=live');
    $page->title = 'Risk, "include=all" | (basics)';
    $page->save();

    expect($names(Selector::bind('template=course, title=?', [$page->title])))->toBe(['live']);
});
