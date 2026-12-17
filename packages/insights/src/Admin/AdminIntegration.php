<?php

declare(strict_types=1);

namespace LynxCms\Insights\Admin;

use Livewire\Livewire;
use LynxCms\Admin\Admin;
use LynxCms\Admin\AdminAccess;
use LynxCms\Admin\Home\AttentionItem;
use LynxCms\Admin\Home\AttentionList;
use LynxCms\Admin\Home\HomeScreen;
use LynxCms\Admin\Navigation;
use LynxCms\Core\Support\Value;

/**
 * Adds the Insights screen to the admin, with the number of open insights in the sidebar and in
 * the home screen's "Needs attention", and a button to them there. Called only when lynxcms/admin is installed.
 *
 * @internal
 */
final class AdminIntegration
{
    private const int NAVIGATION_ORDER = 35;

    private const int HOME_ORDER = 40;

    /** After what visitors sent (forms, 20), before drafts (40). */
    private const int ATTENTION_ORDER = 30;

    public static function register(): void
    {
        Livewire::component('lynx-insights.screen', InsightsScreen::class);
        $canView = fn (): bool => app(AdminAccess::class)->allows('insights.view');
        $open = fn (): ?int => app(ReportView::class)->openCount() ?: null;
        app(Navigation::class)->add('lynx-insights::admin.title', 'lynx.admin.insights', order: self::NAVIGATION_ORDER, visible: $canView, icon: 'lightbulb', badge: $open);
        app(HomeScreen::class)->attention('insights', self::attention(...), $canView, order: self::ATTENTION_ORDER);
        app(HomeScreen::class)->action('see-insights', 'lynx-insights::admin.home_action', fn (): string => route('lynx.admin.insights'), icon: 'lightbulb', visible: $canView, order: self::HOME_ORDER);
        Admin::routes(fn () => Admin::screen('insights', 'lynx-insights::admin.index', 'insights.view')->name('insights'));
    }

    /** One item for all of them: insights are read on their own screen. */
    private static function attention(): ?AttentionList
    {
        $open = app(ReportView::class)->openCount();

        return $open === 0 ? null : new AttentionList([new AttentionItem(
            trans_choice('lynx-insights::admin.home_open', $open),
            route('lynx.admin.insights'),
            Value::string(__('lynx-insights::admin.home_open_detail')),
        )], 1);
    }
}
