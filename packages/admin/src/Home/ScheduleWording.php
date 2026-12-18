<?php

declare(strict_types=1);

namespace LynxCms\Admin\Home;

use LynxCms\Core\Support\Value;

/**
 * What a scheduled change does, or should have done when it is late, in the languages it names.
 *
 * @internal
 */
final class ScheduleWording
{
    /** @param  list<string>  $languages */
    public static function upcoming(string $action, array $languages): string
    {
        return self::words('lynx-admin::home.upcoming.'.$action, $languages);
    }

    /** @param  list<string>  $languages */
    public static function late(string $action, array $languages): string
    {
        return self::words('lynx-admin::home.attention.late.'.$action, $languages);
    }

    /** @param  list<string>  $languages */
    private static function words(string $key, array $languages): string
    {
        $words = Value::string(__($key));

        return $languages === [] ? $words : $words.' '.Value::string(__('lynx-admin::home.upcoming.in', ['language' => self::andList($languages)]));
    }

    /** @param  non-empty-list<string>  $names */
    private static function andList(array $names): string
    {
        $last = array_pop($names);

        return $names === [] ? $last : implode(', ', $names).' '.Value::string(__('lynx-admin::activity.and')).' '.$last;
    }
}
