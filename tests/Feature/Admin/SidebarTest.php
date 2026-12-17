<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use LynxCms\Admin\Livewire\SidebarForm;
use LynxCms\Admin\Navigation;
use LynxCms\Admin\Sidebar\SaveSidebar;
use LynxCms\Admin\Sidebar\SidebarLayout;
use LynxCms\Core\Actions\Roles\AssignRoles;
use LynxCms\Core\Actions\Roles\SaveRole;
use LynxCms\Core\Models\Setting;

/*
 * Arranging the admin's sidebar for everyone (ADR-0169): admin.sidebar saves it, Navigation applies
 * it, and Settings > Sidebar edits it, for people with sidebar.manage.
 */

const PAGES = 'lynx.admin.pages';
const MENUS = 'lynx.admin.menus';
const FIELDS = 'lynx.admin.fields';

beforeEach(function (): void {
    courseSite();
    lynx()->run(SaveRole::class, ['name' => 'arranger', 'grants' => [['permission' => 'admin.access'], ['permission' => 'sidebar.manage']]]);
    lynx()->run(AssignRoles::class, ['user' => '1', 'roles' => ['superuser']]);
    lynx()->run(AssignRoles::class, ['user' => '2', 'roles' => ['arranger']]);
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** @return list<string> the sidebar from top to bottom: routes, and sections as "key: route, route" */
function sidebarShown(): array
{
    return array_map(fn (array $entry): string => isset($entry['items'])
        ? $entry['key'].': '.implode(', ', array_column($entry['items'], 'route'))
        : $entry['route'], app(Navigation::class)->menu());
}

function arrangeSidebar(?array $entries, array $hidden = []): mixed
{
    return lynx()->run(SaveSidebar::class, ['entries' => $entries, 'hidden' => $hidden])->value;
}

/** @return list<string> the routes in a section of the form, or outside sections */
function formLinks(Testable $form, ?string $section = null): array
{
    foreach ($form->get('entries') as $entry) {
        if ($section !== null && ($entry['group'] ?? null) === $section) {
            return $entry['items'];
        }
    }

    return array_values(array_filter(array_map(fn (array $entry): ?string => $entry['item'] ?? null, $form->get('entries'))));
}

it('shows links in the saved order and sections, without the hidden ones', function (): void {
    arrangeSidebar([
        ['item' => MENUS],
        ['group' => 'own-work', 'label' => 'Work', 'items' => [FIELDS, PAGES]],
    ], hidden: ['lynx.admin.forms']);

    $shown = sidebarShown();

    expect($shown[0])->toBe(MENUS)
        ->and($shown)->toContain('own-work: '.FIELDS.', '.PAGES)
        ->and(implode(' ', $shown))->not->toContain('lynx.admin.forms');
    $this->get('/lynx/pages')->assertOk()->assertSee('data-nav-group="own-work" data-open="true"', false);
});

it('puts links the layout does not name in their own section, or after the other links', function (): void {
    arrangeSidebar([['item' => PAGES], ['group' => 'settings', 'items' => [FIELDS]]]);
    app(Navigation::class)->add('Loose', 'acme.loose')->add('Setup', 'acme.setup', group: Navigation::SETTINGS)
        ->group('acme', 'Acme')->add('Inside', 'acme.inside', group: 'acme');

    $shown = sidebarShown();
    $settings = array_find($shown, fn (string $entry): bool => str_starts_with($entry, 'settings: '));

    expect($shown[0])->toBe(PAGES)
        ->and(array_search('acme.loose', $shown, true))->toBeLessThan(array_search($settings, $shown, true))
        ->and($settings)->toStartWith('settings: '.FIELDS.', ')->toContain('acme.setup')
        ->and($shown)->toContain('acme: acme.inside');
});

it('skips links and sections that are gone', function (): void {
    Setting::write(SidebarLayout::SETTING, json_encode(['entries' => [['item' => 'gone.link'], ['group' => 'gone', 'items' => [PAGES]], ['item' => MENUS]]]));

    expect(sidebarShown()[0])->toBe(MENUS)->and(sidebarShown())->toContain(PAGES);
});

it('never shows a link to someone who may not open its screen', function (): void {
    arrangeSidebar([['item' => FIELDS], ['item' => PAGES]]);
    $this->actingAs(new GenericUser(['id' => 2]));

    expect(sidebarShown())->not->toContain(FIELDS)->toContain(PAGES);
});

it('keeps the screen of a hidden link open by its address', function (): void {
    arrangeSidebar([], hidden: [FIELDS]);

    $this->get('/lynx/fields')->assertOk();
});

it('goes back to the default sidebar', function (): void {
    $default = sidebarShown();
    arrangeSidebar([['item' => MENUS]]);
    arrangeSidebar(null);

    expect(sidebarShown())->toBe($default);
});

it('changes nothing in a dry run', function (): void {
    lynx()->run(SaveSidebar::class, ['entries' => [['item' => MENUS]]], dryRun: true);

    expect(SidebarLayout::saved())->toBeNull();
});

it('refuses a layout it can\'t show', function (array $entries, array $hidden = []): void {
    expect(fn (): mixed => arrangeSidebar($entries, $hidden))->toThrow(ValidationException::class)
        ->and(SidebarLayout::saved())->toBeNull();
})->with([
    'an unknown link' => [[['item' => 'nope']]],
    'an unknown hidden link' => [[], ['nope']],
    'a link twice' => [[['item' => PAGES], ['group' => 'settings', 'items' => [PAGES]]]],
    'a section twice' => [[['group' => 'settings', 'items' => []], ['group' => 'settings', 'items' => []]]],
    'a new section without a name' => [[['group' => 'own-x', 'items' => []]]],
    'a section key with markup' => [[['group' => 'x"><b', 'label' => 'X', 'items' => []]]],
    'hiding its own screen' => [[], [SidebarLayout::ROUTE]],
]);

it('is for people with sidebar.manage', function (): void {
    lynx()->run(SaveRole::class, ['name' => 'reader', 'grants' => [['permission' => 'admin.access'], ['permission' => 'pages.view']]]);
    lynx()->run(AssignRoles::class, ['user' => '3', 'roles' => ['reader']]);
    $this->actingAs(new GenericUser(['id' => 2]));
    $this->get('/lynx/sidebar')->assertOk();
    expect(sidebarShown())->toContain('settings: '.SidebarLayout::ROUTE);

    $this->actingAs(new GenericUser(['id' => 3]));

    $this->get('/lynx/sidebar')->assertForbidden();
    Livewire::test(SidebarForm::class)->assertForbidden();
    expect(implode(' ', sidebarShown()))->not->toContain(SidebarLayout::ROUTE);
});

it('moves links by dragging, with the buttons and by choosing a section', function (): void {
    $form = Livewire::test(SidebarForm::class);

    $form->call('sort', PAGES, 1, 'settings');
    expect(formLinks($form, 'settings')[1])->toBe(PAGES)->and(formLinks($form))->not->toContain(PAGES);

    $form->call('step', PAGES, -1);
    expect(formLinks($form, 'settings')[0])->toBe(PAGES);

    $form->call('step', PAGES, -1);
    expect(formLinks($form, 'settings')[0])->toBe(PAGES);

    $form->call('moveTo', PAGES, '');
    expect(formLinks($form))->toContain(PAGES);
});

it('moves a section, but never into another one', function (): void {
    $form = Livewire::test(SidebarForm::class)->call('sort', 'section:settings', 0);
    expect($form->get('entries')[0]['group'])->toBe('settings');

    $before = $form->get('entries');
    $form->call('sort', 'section:access', 0, 'settings');
    expect($form->get('entries'))->toBe($before);
});

it('adds, renames and removes the site\'s own sections', function (): void {
    $form = Livewire::test(SidebarForm::class)->set('newSection', 'Content')->call('addSection')->assertHasNoErrors();
    $key = (string) array_key_first($form->get('labels'));
    $form->call('moveTo', PAGES, $key)->set('labels.'.$key, 'Texts')->call('save')->assertHasNoErrors()->assertRedirect(route(SidebarLayout::ROUTE));

    $section = array_find(app(Navigation::class)->menu(), fn (array $entry): bool => ($entry['key'] ?? null) === $key);
    expect($section['label'] ?? null)->toBe('Texts')->and(array_column($section['items'] ?? [], 'route'))->toBe([PAGES]);

    $form = Livewire::test(SidebarForm::class)->call('removeSection', $key)->call('save')->assertHasNoErrors();
    expect(sidebarShown())->toContain(PAGES)->and($form->get('labels'))->toBe([]);
});

it('asks for a section\'s name', function (): void {
    Livewire::test(SidebarForm::class)->call('addSection')->assertHasErrors('newSection');
});

it('hides and shows a link, but not its own', function (): void {
    $form = Livewire::test(SidebarForm::class)->call('toggle', MENUS)->call('toggle', SidebarLayout::ROUTE)->assertSet('hidden', [MENUS]);
    $form->call('save')->assertHasNoErrors();
    expect(sidebarShown())->not->toContain(MENUS);

    Livewire::test(SidebarForm::class)->assertSet('hidden', [MENUS])->call('toggle', MENUS)->call('save');
    expect(sidebarShown())->toContain(MENUS);
});

it('restores the default from the screen', function (): void {
    $default = sidebarShown();
    Livewire::test(SidebarForm::class)->call('toggle', MENUS)->call('save');
    Livewire::test(SidebarForm::class)->call('restore')->assertRedirect(route(SidebarLayout::ROUTE));

    expect(sidebarShown())->toBe($default);
});

it('keeps a link\'s count when it moves into a section', function (): void {
    arrangeSidebar([['group' => 'own-work', 'label' => 'Work', 'items' => ['lynx.admin.forms']]]);

    $this->get('/lynx/pages')->assertOk()->assertSee('data-nav-badge="lynx.admin.forms"', false);
});

it('lets each section open and close, its button tied to its links', function (): void {
    arrangeSidebar([['group' => 'own-work', 'label' => 'Work', 'items' => [PAGES]]]);

    Livewire::test(SidebarForm::class)
        ->assertSeeHtml(['aria-controls="sidebar-links-settings"', 'id="sidebar-links-settings"'])
        ->assertSeeHtml(['aria-controls="sidebar-links-own-work"', 'id="sidebar-links-own-work"']);
});
