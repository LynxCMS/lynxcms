<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LynxCms\Admin\Livewire\BrandingForm;
use LynxCms\Admin\Livewire\FieldForm;
use LynxCms\Admin\Livewire\LanguageForm;
use LynxCms\Admin\Livewire\NotFoundPageForm;
use LynxCms\Admin\Livewire\PageEditor;
use LynxCms\Admin\Livewire\PageSettings;
use LynxCms\Admin\Livewire\RoleForm;
use LynxCms\Admin\Livewire\TemplateForm;
use LynxCms\Core\Actions\Roles\SaveRole;

/*
 * The admin's edit screens track unsaved changes (issue #294): each root runs lynxUnsaved with
 * the properties its save methods store, and holds the unsaved changes bar. The bar's behavior
 * is tested in a browser (tests/Browser/UnsavedChangesTest.php).
 */

beforeEach(function (): void {
    Storage::fake('local');
    courseSite();
    lynx()->run(SaveRole::class, ['name' => 'editor', 'grants' => [['permission' => 'pages.edit']]]);
    $this->actingAs(new GenericUser(['id' => 1]));
});

it('tracks unsaved changes on each edit screen', function (string $component, array $parameters, string $tracks): void {
    if (($parameters['pageId'] ?? null) === 'courses') {
        $parameters['pageId'] = (int) lynx()->pages->get('/courses/')?->id;
    }

    Livewire::test($component, $parameters)
        ->assertSeeHtml('x-data="lynxUnsaved(')
        ->assertSeeHtml($tracks)
        ->assertSeeHtml('data-unsaved-bar');
})->with([
    'a new field' => [FieldForm::class, [], "save: ['name',"],
    'a field' => [FieldForm::class, ['field' => 'summary'], "save: ['name',"],
    'a new template' => [TemplateForm::class, [], "create: ['name',"],
    'a template' => [TemplateForm::class, ['template' => 'course'], "saveFields: ['order',"],
    'a new language' => [LanguageForm::class, [], "save: ['code',"],
    'a language' => [LanguageForm::class, ['language' => 'pt'], "save: ['code',"],
    'a new role' => [RoleForm::class, [], "save: ['name',"],
    'a role' => [RoleForm::class, ['role' => 'editor'], "save: ['name',"],
    'the branding' => [BrandingForm::class, [], "save: ['name',"],
    'the not found page' => [NotFoundPageForm::class, [], "save: ['page']"],
    'a page' => [PageEditor::class, ['pageId' => 'courses'], "values: 'original'"],
    'a page\'s settings' => [PageSettings::class, ['pageId' => 'courses'], "saveNames: ['names', 'active']"],
]);

it('leaves the bar out when the config turns it off, and keeps the leave warning', function (): void {
    config(['lynx-admin.unsaved_bar' => false]);

    Livewire::test(LanguageForm::class, ['language' => 'pt'])
        ->assertSeeHtml('x-data="lynxUnsaved(')
        ->assertDontSeeHtml('data-unsaved-bar')
        ->assertSeeHtml('data-unsaved-leave');
});
