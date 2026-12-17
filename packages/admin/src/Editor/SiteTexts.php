<?php

declare(strict_types=1);

namespace LynxCms\Admin\Editor;

use LynxCms\Admin\AdminAccess;
use LynxCms\Core\Strings\StringCatalog;

/**
 * Whether the admin links to the Site texts screen: the user may edit pages, and a template declares
 * a site text. Without one the screen is empty. Asked several times per screen, so kept for the request.
 *
 * @internal
 */
final class SiteTexts
{
    public static function areEditable(): bool
    {
        return once(fn (): bool => app(AdminAccess::class)->allows('pages.edit') && app(StringCatalog::class)->siteStrings() !== []);
    }
}
