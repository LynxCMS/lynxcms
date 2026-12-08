<?php

declare(strict_types=1);

namespace LynxCms\Menus\Admin;

use Illuminate\Contracts\View\View;
use Livewire\Component;
use LynxCms\Admin\AdminAccess;
use LynxCms\Admin\Livewire\Concerns\Notifies;
use LynxCms\Core\Pages\Page;
use LynxCms\Core\Support\Value;
use LynxCms\Menus\Admin\Forms\MenuForm;

/**
 * The Menus screen: every menu with its name and how many items it has at the top level, each
 * opening its editor (MenuEditor), and the form for a new menu in a dialog.
 *
 * @internal
 */
final class MenuList extends Component
{
    use Notifies;

    /** The last notice, for screen readers and tests. */
    public ?string $status = null;

    public MenuForm $newMenu;

    public function boot(AdminAccess $access): void
    {
        $access->authorizeScreen('menus.manage', Value::string(__('lynx-menus::admin.denied')));
    }

    /** Links from before menus had a screen each (menus?menu=3&item=9) open that menu's screen. */
    public function mount(): void
    {
        $menu = request()->query('menu');

        if (is_string($menu) && ctype_digit($menu)) {
            $item = request()->query('item');
            $this->redirectRoute('lynx.admin.menus.edit', array_filter(['menu' => (int) $menu, 'item' => is_string($item) && ctype_digit($item) ? (int) $item : null]));
        }
    }

    /** Creates the menu (menus.create) and opens its editor; errors show in the dialog. */
    public function createMenu(): void
    {
        $menu = lynx()->menus()->create($this->newMenu->name, $this->newMenu->title);

        if ($menu instanceof Page) {
            $this->newMenu->reset();
            $this->notifyAfterRedirect(Value::string(__('lynx-menus::admin.list.created')));
            $this->redirectRoute('lynx.admin.menus.edit', ['menu' => $menu->id], navigate: true);
        }
    }

    public function render(): View
    {
        $menus = lynx()->menus()->all();
        $counts = lynx()->pages->childCounts($menus->ids(), 'include=all');

        return view('lynx-menus::admin.list', [
            'menus' => array_values($menus->map(fn (Page $menu): array => [
                'id' => (int) $menu->id,
                'name' => $menu->name(lynx()->languages->default()),
                'title' => Value::string($menu->get('title')),
                'items' => $counts[(int) $menu->id] ?? 0,
            ])),
            'languages' => MenuLanguages::all(),
        ]);
    }
}
