<?php

declare(strict_types=1);

namespace LynxCms\Admin\Home;

/**
 * Things of one kind that wait for someone, for HomeScreen::attention(). The home screen shows the
 * first few, and links to the rest when there are more.
 *
 * @api
 */
final readonly class AttentionList
{
    /**
     * @param  list<AttentionItem>  $items  the most urgent first; a few are enough
     * @param  int  $total  how many there are, with those not in $items
     * @param  string|null  $url  where all of them are
     * @param  string|null  $more  the link's text, such as "See all 12 drafts"
     */
    public function __construct(
        public array $items,
        public int $total,
        public ?string $url = null,
        public ?string $more = null,
    ) {}
}
