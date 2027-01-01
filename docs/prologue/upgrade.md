---
title: Upgrade Guide
description: How to update Lynx, and what to check between releases.
order: 2
---

# Upgrade Guide

## Updating

Update every Lynx package together, since they share one version:

```bash
php artisan lynx:backup                 # a content package, in case you need to compare
composer update "lynxcms/*" --with-all-dependencies
php artisan lynx:migrate                # asks whether the database is backed up, or offers to back it up
php artisan optimize                    # if you cache config, routes and views
```

After `composer update`, Composer lists any Lynx package with database changes waiting. `lynx:migrate` runs only Lynx's migrations, and `--force` skips its question in deploy scripts. Back up the database first; a content package is not a database backup (see [Backups](/deeper/schema-and-content#backups)). With the [Backups](/modules/backups) module installed, `lynx:migrate` offers to make the backup, and `--force --backup` makes it without asking.

To go back to the previous version on a live site, restore that database backup. Don't roll Lynx's migrations back with `migrate:rollback` there: dropping its tables drops the content in them, and the tables each field keeps (`lynx_f_*`) belong to no migration, so a rollback can't bring the site back to how it was. Rolling back works in development, where `migrate:refresh` may take Lynx's migrations with the app's.

## From 0.1.70 to 0.1.71

No database changes, so `lynx:migrate` has nothing to run. Run `composer update` rather than updating only the `lynxcms/*` packages: Livewire 4.4.14 and the other fixes listed in the [release notes](/prologue/release-notes) come with it. An app that pins Livewire, Fortify, CommonMark, html-sanitizer or laravel-backup-restore below the new minimums has to raise its pin first. Nothing else needs a change.

## From 0.1.69 to 0.1.70

No database changes, so `lynx:migrate` has nothing to run. An app that publishes or overrides the view `components/home/stats` should compare it with the new one, which shows a stat's `detail`. Nothing else needs a change.

## From 0.1.68 to 0.1.69

No database changes, so `lynx:migrate` has nothing to run. Publishing a draft no longer replaces values the draft did not change (ADR-0171).

- Code that publishes drafts should expect a `ValidationException` under the key `conflict` when the live page changed a value the draft also changed. Pass `overwrite: true` to `publishDraft()`, or `"overwrite": true` to `pages.publish_draft`, to publish the draft's values over them.
- A scheduled draft publish that meets such a conflict fails, and the home screen lists it under **Needs attention**.
- An app that publishes or overrides the page editor's view `livewire/page-editor` should compare it with the new one.
- Code that builds `SaveDraft` or `PublishDraft` with `new` must pass their new services, or run them with `lynx()->run()`.
- Nothing else needs a change.

## From 0.1.67 to 0.1.68

No database changes, so `lynx:migrate` has nothing to run. The home screen's lists of drafts, new form submissions and open insights are now parts of one panel, **Needs attention** (ADR-0170).

- `HomeScreen::remove('drafts')` and `remove('forms')` still take them out. `move()` with these keys now orders them within Needs attention, so a column passed with them has no effect. The whole panel has the key `attention`.
- The stats `languages` and `insights` are gone. Add a stat of your own to keep a number there.
- An app that publishes or overrides the views `home/drafts`, `home/upcoming` or `components/home/stats` should compare them with the new ones. `home/drafts` and the forms module's `admin/home-panel` no longer exist.
- Nothing else needs a change.

## From 0.1.66 to 0.1.67

Library files gain posters, captions and transcripts, so run `php artisan lynx:migrate`.

- In 0.1.66, the daily `lynx:media:prune` deleted the thumbnails that `<x-lynx-embed as-image>` stores. They are downloaded again when their pages are next rendered, which needs a queue worker, or the `sync` queue. With the page cache on, run `php artisan lynx:page-cache --clear` once, so stored pages stop pointing at deleted files.
- Code that constructs `UpdateMedia` with `new` runs it with `lynx()->run(UpdateMedia::class, ...)` instead. Code that runs it with `lynx()->run()` needs no change.
- Nothing else needs a change.

## From 0.1.65 to 0.1.66

The media library adds tables, so run `php artisan lynx:migrate`. Then run `php artisan lynx:media:backfill` once: it gives the images, video and audio your pages already hold rows in the library.

- Give roles the new `media.view`, `media.upload`, `media.manage` and `media.delete` permissions where their editors should see or change the library. Superusers have them.
- A deleted page's images, video and audio now stay in the library. Its documents are deleted with it, as before.
- `<x-lynx-embed as-image>` downloads a video's thumbnail in a queued job, so it needs a queue worker, or the `sync` queue.
- Code that constructs `StoreMedia` with `new` runs it with `lynx()->run(StoreMedia::class, ...)` instead. Code that runs it with `lynx()->run()` needs no change.
- A published `config/lynx-media.php` needs no change: the new `library` settings fall back to their defaults.

## From 0.1.64 to 0.1.65

No database changes. In a quoted selector value, `\\`, `\"` and `\'` are now escapes: `title="a\\b"` matches `a\b`. A selector that meant such a backslash literally needs a second one. Code that pastes a visitor's words into a selector can move to `Selector::bind()` or `Selector::sanitize()` (see [Values in a selector](/basics/visitor-input#values-in-a-selector)).

## From 0.1.63 to 0.1.64

No database changes. Run `composer update "lynxcms/*" --with-all-dependencies` to get symfony/html-sanitizer 8.1.12, the security fix.

## From 0.1.62 to 0.1.63

Insights adds a column, so sites with Insights run `php artisan lynx:migrate`.

- To back up the database, run `composer require lynxcms/backup` and `php artisan lynx:migrate`, then set the backup disks. See [Backups](/modules/backups).
- With a backup module installed, approving an insight backs up the database first. `LYNX_INSIGHTS_BACKUP=never` turns that off.
- Code that constructs `ApproveInsight` with `new` passes an `ApprovalBackups` as its fourth argument. Code that runs it with `lynx()->run()` needs no change.
- Nothing else needs a change.

## From 0.1.61 to 0.1.62

No database changes, unless you install Insights.

- To try [Insights](/modules/insights), run `composer require lynxcms/insights` and `php artisan lynx:migrate`. Approving an insight's plan needs a queue worker.
- Nothing else needs a change.

## From 0.1.60 to 0.1.61

No database changes.

- An app with a published `config/lynx-static.php` adds `'lynx-cache.trash-*'` to its `exclude` list, so a static export leaves out page cache folders a flush left behind.
- Texts in matrix block views now show in the admin. Check that the keys of their `@string` calls don't clash with the keys of the templates that offer those blocks: `php artisan lynx:strings:scan` reports keys declared twice with different texts.

## From 0.1.59 to 0.1.60

No database changes.

- A role must hold `pages.view` on the pages its fields reference. Saves that add a reference to another page are refused with a validation error. The admin's page pickers already offered only those pages; check roles used by code, MCP clients or the API.
- Roles with only `forms.view` can no longer archive submissions, mark them spam or write notes. Give `forms.manage` to roles that should.
- Forms in code whose date questions took other text than `Y-m-d` now refuse it.
- Set `livewire.temporary_file_upload.rules` to the largest file your forms take, as described in [Forms](/modules/forms).
- Make sure `APP_URL` is the site's address: redirects and hreflang links are built from it.

## From 0.1.58 to 0.1.59

No database changes, and nothing to do. Field access applies only to fields whose **Access** tab you turn on (or whose settings have `access`); every other field works as before.

## From 0.1.57 to 0.1.58

No database changes.

- `pages.save` now refuses values for locked fields (`editor: locked` on a template, or `locked` on a field) from people in the admin, MCP clients and the AI agent. If code of yours writes such a field during a web request, such as a webhook's controller, wrap the save in `lynx()->actingAs(Actor::system(), ...)`. Artisan commands, queued jobs and the scheduler write them as before. See [Locked fields](/basics/templates-and-fields#locked-fields).
- Code that reads `TemplateField::editor()` gets `FieldDisplay::Open` for a locked field: check `isLocked()` instead.

## From 0.1.56 to 0.1.57

No database changes.

- With `lynxcms/forms` installed, existing sites get the form's new **Delete submissions after (days)** and **Mail a daily summary instead of each submission** settings the next time `forms.install` runs, for example when someone creates a form in the admin. To add them now: `php artisan tinker --execute="lynx()->run(LynxCms\\Forms\\Actions\\InstallForms::class)"`.

## From 0.1.55 to 0.1.56

One new table, `lynx_page_references`, which lists every link from a page field or rich text to another page.

- Run `php artisan lynx:migrate`. The migration creates the table and fills it from the values pages already hold, one pass over every page, so it takes longer than usual on a large site. Rows it adds have no `created_at`.
- If anything writes field tables without Lynx's actions, such as a script or an SQL import, run `php artisan lynx:page-references:rebuild` afterwards. `--dry-run` counts the rows that differ first. Saves keep the table current otherwise.
- `lynx()->pages->backlinks()` and the trash warning read the new table. They no longer list values of fields a page's template stopped using, or drafts that are not published yet.
- The Settings tab's **Linked from** panel moved to the page editor's **References** tab. **Settings › Page references** reports broken links, pages nothing links to, and the most linked pages.
- Roles that should rebuild the table from the admin or through an agent need the new `page_references.manage` permission. Superusers have it.
- Sort keys, the search index, media folders, and page password caches now update even while `Event::fake()` is on. Tests that faked events to leave the search index out of date need another way, such as deleting its rows.
- Code that reads every `ReferencesPages` field's value as a list of page ids should skip `TextareaType`, which now implements the interface for rich text links.
- Code that used the internal `LynxCms\Core\Pages\PageReferences` class: it is renamed `PageLookup`.
- `update()` on templates, fields and languages refuses keys its action doesn't know, where it used to ignore them. Search your code for camelCase keys such as `'hasUrl'` in `update()` calls and write them in snake_case (`'has_url'`). [Naming](/getting-started/concepts#naming) lists which names use which case.
- `create()` is new beside `add()` on fields, templates and languages. The docs now use it; `add()` keeps working.

## From 0.1.54 to 0.1.55

No database changes. Static exports now link to the site from its root (`/about`) rather than with the full address, so one export works on any host. If you serve an export from a subfolder, or need full addresses for another reason, set `LYNX_STATIC_RELATIVE_LINKS=false`.

## From 0.1.53 to 0.1.54

No database changes and nothing to change in your code.

## From 0.1.52 to 0.1.53

No database changes.

- Code that passes a `$scope` to `lynx()->pages->find()` or `childCounts()`: drop the argument.
- Modules that call `SchemaOwners::register()`: register templates and fields on `LynxCms\Core\Schema\SchemaOwners` instead of the admin's class of the same name.
- Code that uses a class now marked `@internal` keeps working, without a promise that it will. The release notes list what to use instead; for the trash, `lynx()->pages->inTrash($page)` replaces the internal `Trash` class.
- If your app configures Fortify itself, **Account security** now changes the password through your `UpdatesUserPasswords`, and replacing a temporary password fires Laravel's `PasswordReset` event, so your listeners for it run too.
- If you published the Forms module's views (`lynx-forms-views`), publish them again, or add the `aria-describedby` links to their fields from the package's `fields/` views.
- Admin modules: give error messages `data-error-for` with the error's key and `role="alert"` (see [Extending the admin](/admin/extending#error-messages)).

## From 0.1.51 to 0.1.52

No database changes and nothing to change in your code.

## From 0.1.50 to 0.1.51

One new table, for temporary passwords. Sign-in changes on every site, so read this before you update a live one.

- Run `php artisan lynx:migrate`.
- **Two-factor authentication is now required for the admin.** On their next visit, everyone who opens the admin is sent to **Account security** to set it up. It needs Fortify's `TwoFactorAuthenticatable` trait on your user model (see [Your user model](/admin/sign-in#your-user-model)); without it nobody is asked and `lynx:doctor` warns. Add `LYNX_ADMIN_REQUIRE_TWO_FACTOR=false` to your local `.env` to work without it.
- Remove `LYNX_OPEN_UNTIL_ROLES` from your `.env` files: it no longer does anything. A site where nobody holds a role needs a superuser first: `php artisan lynx:superuser`. Tests that set `lynx.permissions.open_until_roles` find users without a role refused too: give the user they sign in as a superuser role with `lynx()->run(SaveRole::class, ['name' => 'superuser', 'superuser' => true])`, then `lynx()->run(AssignRoles::class, ['user' => '1', 'roles' => ['superuser']])`.
- If you set `LYNX_REGISTRATION_ROLE`, remove it and give that role in your own registration code, such as Fortify's `CreateNewUser`, as [People who sign up](/admin/permissions#people-who-sign-up) shows. Existing `guest` roles and their assignments stay and grant nothing.
- Code that runs `users.invite` must now pass at least one role.
- After a password change, users signed in on other devices sign in again. Nothing to configure.

## From 0.1.49 to 0.1.50

No database changes and nothing to change in your code.

- If your site has published `config/lynx-admin.php`, add `'es' => 'Español'` to its `locales` so editors can pick Spanish. Sites without a published config get Spanish on their own.

## From 0.1.48 to 0.1.49

No database changes and nothing to change in your code.

- With `lynxcms/forms` installed, the form builder's condition gets its new box, labels and help the next time `forms.install` runs, for example when someone creates a form in the admin. To update it now: `php artisan tinker --execute="lynx()->run(LynxCms\\Forms\\Actions\\InstallForms::class)"`.

## From 0.1.47 to 0.1.48

- Run `php artisan lynx:search-index` once, so pages already saved are found by their singular and plural forms (ADR-0119). Until then search finds everything it found before.
- `!=` on a translatable field now finds pages without a value too, as it always did on shared fields (ADR-0121). Where a selector relied on those pages being left out, add an empty clause: `summary!=Draft` becomes `summary!=, summary!=Draft`.
- Rebuilding the search index (`search.rebuild`, also from an MCP client or the agent) now needs the new `search.manage` permission instead of `schema.manage` (ADR-0120). Superusers have it. Give it to the roles that rebuilt the index before.
- `LYNX_ADMIN_PREFIX` is now checked when the app boots (ADR-0122). An empty value, or one that is not a URL path such as `back office`, stops the app with a message saying what to set. Before, an empty one put the admin over the site's URLs. Check `.env` on each server, or set the path with `php artisan lynx:admin-path`.
- Lynx's own lists on the home screen are panels now, at orders 10 and 20 (ADR-0123). A module or app panel registered with an order of 20 or less now shows among them instead of below. Give it an order above 20 to keep it where it was. `HomeScreen::panels()` returns Lynx's lists too.
- The admin's branding colors now come from a `<style>` element instead of a `style` attribute on `<html>`. The accent tokens are `!important`, so they still win over themes and site stylesheets. A site stylesheet that set `--primary` on `html` to beat the branding no longer does; use Settings › General or `lynx-admin.branding` instead.
- Optional: give help text under the fields of your own admin screens the `lynx-field-help` class, to match Lynx's smaller help text.

## From 0.1.41 to 0.1.42

- Run `php artisan lynx:migrate`: Page Finder keeps saved searches in a new table, and apps whose user model keeps users in a table not named `users` get the `lynx_language_id` column.
- `lynx:export` no longer copies media files by default. Add `--with-files` where you need them, such as a production export for a developer's machine or a content folder that CI builds a static site from. Drop `--without-files` from scripts: the option is gone, and the default now does what it did.
- Modules that call the admin's `SchemaOwners::register()` should call `LynxCms\Core\Schema\SchemaOwners::register()` from their service provider instead (ADR-0115). The admin's method still works and is deprecated.
- Schema editing is now a core setting, `lynx.schema_editing` (env `LYNX_SCHEMA_EDITING`), and it covers every way of changing the schema, not only the admin's screens (ADR-0117). Rename `LYNX_ADMIN_SCHEMA_EDITING` in `.env`; the old name is still read. If you published `config/lynx-admin.php` and set `schema_editing` there, move it to `config/lynx.php`: the admin no longer reads it. Where schema editing is off, an MCP client or the agent that changed templates or fields before is now refused, and so is enabling a module that adds fields to a template from the admin (such as page passwords): add those to the schema files instead.

## From 0.1.36 to 0.1.37

- Run `php artisan lynx:migrate`: machine translations record the language they came from, so Lynx can tell when that text changes. Existing machine translations are taken as translated from the default language.

## From 0.1.29 to 0.1.30

- Templates no longer come with their `fields` relation loaded. Read a template's fields with `lynx()->templates->fields($template)`, which keeps their order and the settings each template gives them. Code that reads `$template->fields` still works, at one query per template, but fails in an app that calls `Model::preventLazyLoading()`.
- `Publication` now takes a dependency. Resolve it from the container (`app(Publication::class)` or a constructor argument) instead of writing `new Publication`.
- If you published the forms views, compare your `components/form.blade.php` with the new one: it now mounts the form with `$parameters()`, which carries the page's language and `lazy`. Your copy keeps working, without those.
- On SQLite, set `SESSION_DRIVER=file` in `.env` if your app keeps sessions in the database, the default of a new Laravel app ([Deployment](/deeper/deployment#keep-sessions-in-files)).

## From 0.1.27 to 0.1.28

- Run `php artisan lynx:install` again to get the `simple-page` template that new sites start with. It adds only what's missing, so it's safe on a site with content. The New page screen no longer offers the `not-found` template.

## From 0.1.26 to 0.1.27

- `strings.save` with site texts now needs `pages.edit` on the home page, as the Site texts screen always did. A role limited to a branch or a template can still edit its own pages' texts. Give it `pages.edit` on the home page if it should change site texts through MCP or the agent.

## From 0.1.25 to 0.1.26

- The admin's sign-in and account screens, sidebar, search box, link dialog, page tree, page editor, schema screens, roles, users and module screens follow the admin's language, which is the app's locale until you set one. A site with `APP_LOCALE=pt` shows them in Portuguese: set `LYNX_ADMIN_LOCALE=en` to keep them in English. See [The admin's language](/admin/#the-admin-s-language).
- If you copied admin views into `resources/views/vendor/lynx-admin`, your copies stay in English until you compare them with the new ones.
- If you translated the admin's BlatUI strings, such as `Show password`, in `lang/{code}.json`, move them to `lang/vendor/lynx-admin/{code}/shell.php`.

## From 0.1.24 to 0.1.25

- Selectors leave out pages whose template has no URL. Selectors that name such a template (`template=promo`), read below such a page, or name pages by `id=` still find them. A selector that found them otherwise, such as `parent=/` or `title%=launch`, needs `include=no_url`.
- A page field's `templates` now holds on every save, not only in the admin. Code that adds a page of another template to such a field, from an import, a seeder or an agent, fails with "Pick pages that use …": widen the field's `templates`, or set the template's own for that use. Pages a field already holds stay.

## From 0.1.23 to 0.1.24

- Selectors now read `has_draft` and `has_schedule` as the page's state, so a field with either name can no longer be found by a selector, and new fields can't take them. If your site has one, create a field with another name, move its values with a seeder of your own, and update the templates and selectors that use it.
- The admin's default font is Geist, for body text and headings. If you published `config/lynx-admin.php`, your copy still names Inter and monospace headings: set `appearance.font` to `geist` and `appearance.heading_font` to `sans` for the new look, or keep yours.

## From 0.1.22 to 0.1.23

- Run `php artisan lynx:phpstan`. Text fields are now typed `TranslatableValue|null` (translatable) or `SharedValue|null`, as they read at runtime, so PHPStan reports code that calls a method on a field that may be empty, such as `$page->title->value()`. Use `$page->title?->value()`, cast with `(string) $page->title` (an empty field gives `''`), or check it first.

## From 0.1.21 to 0.1.22

- A translatable text with no value in the current language's fallback chain now reads as `null`, even when another language holds a value. If your code reaches other languages through such a field, as in `$page->title->in('fr')` or `->has('fr')`, read them with `$page->getLanguageValue('fr', 'title')` instead, which works whatever the current language is. Templates that worked around the empty object, such as `(string) $page->title !== ''`, keep working and can go back to `@if ($page->title)`.

## From 0.1.19 to 0.1.20

- Run `php artisan lynx:install`. It creates the page not found, `/not-found/` with a `not-found` template, unless someone already chose a page or none. Then add `resources/views/templates/not-found.blade.php` in your site's layout ([The page not found](/basics/views#the-page-not-found)). Until the view exists, rendering it fails, the error is reported, and Laravel's own 404 answers as before.

## From 0.1.18 to 0.1.19

- `lynx:phpstan-stub` is now `lynx:phpstan`, and writes `lynx/phpstan/types.php` instead of a stub. In `phpstan.neon`, remove `lynx/phpstan/Page.stub` from `stubFiles`, include `vendor/lynxcms/core/phpstan/extension.neon`, and delete the old stub.

## From 0.1.17 to 0.1.18

- If you use the page cache with visibility rules of your own, give each rule an `audience()` (`VariesByVisitor`). A rule without one now keeps pages out of the cache, since Lynx can't tell who sees what.
- `ask(confirm: ...)`, and `lynx:ask` without `--apply`, now replay an approved plan in a new transaction instead of committing the one the agent worked in. A run also stops after two minutes (`LYNX_AI_PLAN_SECONDS`).
- Run `php artisan lynx:migrate`: invitation tokens move to their own table. Invitations already sent keep working.
- File questions in forms that list no types now take only documents, images, spreadsheets, presentations and zip files (`FormField::DEFAULT_EXTENSIONS`). If a form must take anything, give it `extensions(['*'])`, or `*` in the builder's file types.

## From 0.1.16 to 0.1.17

A security release with no database changes. Read each point before updating a live site:

- A user without a role no longer has every right while no one holds a role. If nobody on your site has a role yet, nobody can open the admin after the update: run `php artisan lynx:superuser` and give your account's email (it creates the account if there is none). Sites that already have a superuser see no change.
- Web requests with nobody signed in run actions as a visitor, who may only run actions open to everyone. Code that writes on a visitor's behalf (a webhook, a public form of your own) must say so with `lynx()->actingAs(Actor::system(), fn () => ...)`; without it, it now fails with an authorization error.
- Files and images fields no longer accept types a server or a browser runs, even if their extensions setting lists one (`php`, `html`, `svg`, `js`…). Files already stored stay where they are; check public disks for any you did not expect.
- `media.store` no longer downloads from hosts on your own network. If an importer downloads from one, add it to `downloads.allowed_hosts` in `config/lynx-media.php`.
- MCP clients on the web route need a token made with the `lynx:mcp` ability: `$user->createToken('assistant', ['lynx:mcp'])`. Tokens with every ability (`['*']`) are refused too; set `lynx.mcp.web.ability` to `''` to accept any token.
- `media.store` no longer takes an `upload` path. Send the file's contents as `base64`, with a `filename`.
- Templates that list page references now get only published pages, out of the trash, on the site. The admin still gets every page.
- MCP clients and `lynx:ask` acting for no user need `LYNX_ANONYMOUS_ROLE` on every site, as they already did on sites with roles.

## From 0.1.15 to 0.1.16

No changes needed. Public fields keep their files and URLs. Before turning a field private on a server with several machines, make sure `LYNX_MEDIA_PRIVATE_DISK` is a disk every machine reads, such as S3 without public access.

## From 0.1.14 to 0.1.15

No changes needed.

## From 0.1.13 to 0.1.14

No changes needed.

## From 0.1.12 to 0.1.13

No changes needed.

## From 0.1.11 to 0.1.12

- With `lynxcms/forms` installed, existing sites get the new form setting the next time `forms.install` runs, for example when someone creates a form in the admin. To add it now: `php artisan tinker --execute="lynx()->run(LynxCms\\Forms\\Actions\\InstallForms::class)"`.

## From 0.1.10 to 0.1.11

No changes needed. Strings in `lang/pt.json` now show on `pt-PT` pages; if you copied them into `lang/pt-PT.json` to work around it, you can remove the copies.

## From 0.1.9 to 0.1.10

- With `lynxcms/forms` installed, run `php artisan lynx:migrate`: submissions get a `user_id` column.

## From 0.1.8 to 0.1.9

No changes needed.

## From 0.1.7 to 0.1.8

No changes needed.

## From 0.1.6 to 0.1.7

No changes needed.

## From 0.1.5 to 0.1.6

No changes needed.

## From 0.1.4 to 0.1.5

No changes needed. If your app has its own `config/fortify.php`, the Users screen offers invitations again, and the admin's user menu links to Account security.

## From 0.1.3 to 0.1.4

- Run `php artisan lynx:install` once. It is safe to run again, and adds the new `guest` role to an existing site.
- If your site lets visitors sign up, make sure someone is a superuser (`php artisan lynx:install --user=ID`) before the next sign-up: it turns the permission checks on for everyone.
- If your schema files are applied with `--force`, export them again so they include the `guest` role.

## From 0.1.2 to 0.1.3

No changes needed. If you start new environments from a content package, use the new order: migrate, `lynx:import --with-schema`, then `lynx:install --user=…` (see [Content packages](/deeper/schema-and-content#content-packages)). Running `lynx:install` before the import still works, but it leaves the installed default language, home template and `title` field with uuids your schema files don't know.

## From 0.1.1 to 0.1.2

No changes needed for most sites. Check these if they apply to you:

- **Scripts that delete templates.** `templates.delete` now refuses with the pages that use the template, in a longer message. If you parse the message, match on the start, "Template [name] is used by".
- **Fields created on one-language sites** are now translatable when their type allows it (text, textarea and URL). Existing fields keep their setting. If you create fields from code with `translatable: false`, nothing changes.
- **A monorepo clone** (only when you work on Lynx itself): `packages/admin/dist` is no longer committed. Run `npm --prefix packages/admin ci` once and `composer assets` to build it. Installs from Packagist are unaffected.

## From 0.1.0 to 0.1.1

- **Run `php artisan lynx:migrate`** if you installed a module with migrations (page cache, forms, media and others) without running `migrate` afterwards. Its screens answered 500 until then.
- **Module authors:** register admin screens with `Admin::screen()` or a controller, not a closure. A closure route written on the same line as `Admin::routes()` breaks once routes are cached (see [Extending the admin](/admin/extending#a-new-screen)).
