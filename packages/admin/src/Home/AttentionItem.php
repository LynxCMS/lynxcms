<?php

declare(strict_types=1);

namespace LynxCms\Admin\Home;

/**
 * One thing that waits for someone, in a list of the home screen's "Needs attention" (AttentionList).
 *
 * @api
 */
final readonly class AttentionItem
{
    /**
     * @param  string  $detail  why it waits, in a few words
     * @param  string|null  $aside  since when, or another short fact at the end of the row
     * @param  string|null  $asideTitle  more about it on hover, such as the exact time
     * @param  string|null  $badge  a word for what went wrong, in red
     */
    public function __construct(
        public string $title,
        public string $url,
        public string $detail,
        public ?string $aside = null,
        public ?string $asideTitle = null,
        public ?string $badge = null,
    ) {}
}
