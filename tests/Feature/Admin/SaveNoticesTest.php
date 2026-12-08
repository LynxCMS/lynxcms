<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Livewire\Livewire;
use LynxCms\Admin\Livewire\FieldForm;
use LynxCms\Admin\Livewire\LanguageForm;
use LynxCms\Admin\Livewire\PageCreator;
use LynxCms\Admin\Livewire\RoleForm;
use LynxCms\Admin\Livewire\TemplateForm;
use LynxCms\Core\Actions\Roles\SaveRole;

/*
 * Every save in the admin shows a green notice. A save that opens another screen (a new record,
 * a renamed one, the list after a delete) keeps its notice in the session for that screen.
 */

beforeEach(function (): void {
    courseSite();
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** The notice kept for the next screen is a green one with wording. */
function expectNoticeForNextScreen(): void
{
    $notice = session('lynx-notify');

    expect($notice['type'] ?? null)->toBe('success')
        ->and($notice['message'] ?? '')->not->toBe('');
}

it('keeps a notice for the new field\'s screen', function (): void {
    Livewire::test(FieldForm::class)->set('name', 'subtitle')->set('type', 'text')->call('save')->assertHasNoErrors()->assertRedirect();

    expectNoticeForNextScreen();
});

it('keeps a notice for the new language\'s screen', function (): void {
    Livewire::test(LanguageForm::class)->set('code', 'es')->set('name', 'Español')->call('save')->assertHasNoErrors()->assertRedirect();

    expectNoticeForNextScreen();
});

it('keeps a notice for a language whose code changed', function (): void {
    Livewire::test(LanguageForm::class, ['language' => 'pt'])->set('code', 'pt-pt')->call('save')->assertHasNoErrors()->assertRedirect();

    expectNoticeForNextScreen();
});

it('keeps a notice for the list after deleting a language', function (): void {
    Livewire::test(LanguageForm::class, ['language' => 'pt'])->call('confirmDelete')->call('delete')->assertRedirect();

    expectNoticeForNextScreen();
});

it('keeps a notice for the new role\'s screen', function (): void {
    Livewire::test(RoleForm::class)->set('name', 'writer')->call('save')->assertHasNoErrors()->assertRedirect();

    expectNoticeForNextScreen();
});

it('keeps a notice for the list after deleting a role', function (): void {
    lynx()->run(SaveRole::class, ['name' => 'writer', 'grants' => [['permission' => 'pages.edit']]]);

    Livewire::test(RoleForm::class, ['role' => 'writer'])->call('confirmDelete')->call('delete')->assertRedirect();

    expectNoticeForNextScreen();
});

it('keeps a notice for the new template\'s screen', function (): void {
    Livewire::test(TemplateForm::class)->set('name', 'workshop')->set('label.default', 'Workshop')->call('create')->assertHasNoErrors()->assertRedirect();

    expectNoticeForNextScreen();
});

it('keeps a notice for the new page\'s editor', function (): void {
    Livewire::test(PageCreator::class, ['parentId' => (int) lynx()->pages->get('/courses/')?->id])
        ->set('values.title.default', 'Agile Leadership')
        ->call('create')->assertHasNoErrors()->assertRedirect();

    expectNoticeForNextScreen();
});
