---
title: Artisan commands
description: Every lynx:* command.
order: 2
---

# Artisan commands

Commands are grouped by what they are for. A command a module adds says which module it needs.

## Installing and the schema

Set up a site, and read or change its languages, fields and templates.

| Command | Does |
| --- | --- |
| `lynx:install --user= --modules= --migrate` | Asks which free modules to add and adds them with Composer (`--modules=admin,menus` names them), then the default language, root page and roles. With the admin installed and no superuser yet, offers to create one; `--user` (an id or email) makes an existing account one instead. |
| `lynx:migrate --force --backup` | Lists the database changes waiting in Lynx packages, asks whether the database is backed up, then applies them; `--force` skips the question. With `lynxcms/backup`, it offers to back up first, and `--backup` backs up without asking. Installs Lynx afterwards when it is not installed yet. |
| `lynx:languages` | Lists the languages. |
| `lynx:templates template --json` | Lists the templates with their pages, fields and whether they have a view, the site's first and those Lynx and its modules own (menus, trash, settings) in a second table with their owner; with a template, its fields in order with their type, section and tab. Tables wrap to fit the terminal. |
| `lynx:fields --unused --json` | Lists the fields with their type and where they are used: templates, and the items of repeaters and matrices, with module fields in a table of their own; `--unused` keeps those nothing uses. With `--json`, each template or field has an `owner`, `null` for the site's. |
| `lynx:draft path --dry-run --no-views --force-views --prune-fields --stub --from-site --json-schema` | Builds languages, fields, templates and unpublished pages from a short YAML draft, with a starting view for each template with a URL it creates or changes that has none; `--from-site` writes the site's schema as a draft. See [Drafting the schema](/basics/templates-and-fields#drafting-the-schema). |
| `lynx:schema:export --path=` | Writes the schema as YAML (default `lynx/schema`). |
| `lynx:schema:apply --path= --dry-run --force` | Applies schema files; `--force` also deletes what the files lack. |

## Views and code

Start views, and let IDEs and PHPStan know the type of each `$page->field`.

| Command | Does |
| --- | --- |
| `lynx:make:view template --all --layout= --all-tabs --force --no-blocks` | Writes a starting view for a template, or every template whose pages have none, with its fields printed, and a view for each block type of its matrix fields that has none. See [Views](/basics/views#starting-a-view). |
| `lynx:strings:scan` | Lists the editable strings each template's view declares with `@string`, and reports problems. Templates without a view, such as settings pages and menus, are counted, not listed. See [Views](/basics/views#checking-your-strings). |
| `lynx:ide-helper --path=` | Writes `_ide_helper_lynx.php`, so editors autocomplete `$page->field` and `$item->field` with their types. See [Autocomplete in your editor](/deeper/custom-field-types#autocomplete-in-your-editor). |
| `lynx:phpstan --path=` | Writes the field types Lynx's PHPStan extension reads, so `$page->field` and `$item->field` are checked (default `lynx/phpstan/types.php`). |
| `lynx:find "selector" --lang= --sql` | Runs a selector; `--sql` shows the query. |

## Content and backups

Move content between sites, and keep copies of it.

| Command | Does |
| --- | --- |
| `lynx:export path --with-files` | Writes a content package (a directory or a `.zip`). Media files stay out unless `--with-files` asks for them, as a large site's media can take long to copy; machines can [download them from production](/deeper/live-site#media-from-production) instead. |
| `lynx:import path --with-schema --prune --without-events --dry-run` | Imports a content package. `--without-events` mutes the events of each page; listeners get one `ContentBatchChanged` at the end. |
| `lynx:backup` | Writes a content backup, files included, and keeps the newest ones. Content only: back up the database as well. |
| `lynx:backup:database --reason=` | Backs up the database to the backup disks: SQLite as a copy of its file, PostgreSQL with `pg_dump`. Scheduled daily at 02:00 unless `LYNX_BACKUP_SCHEDULE` says otherwise. Needs `lynxcms/backup`. See [Backups](/modules/backups). |
| `lynx:backup:restore id --files` | Replaces the database with a backup, after you type the database's name. The site is in maintenance mode meanwhile, and a safety backup holds the database as it was. Then it runs `lynx:migrate`. `--files` also puts back the files the backup holds. Needs `lynxcms/backup`. See [Restoring a backup](/modules/backups#restoring-a-backup). |

## Upkeep

Check a site and rebuild what Lynx keeps beside its content. Saves keep these current; the rebuilds are for after an upgrade or a change made outside Lynx's actions.

| Command | Does |
| --- | --- |
| `lynx:doctor --json` | Looks for problems in the site's setup and structure, each with a fix. See [Checking a site](#checking-a-site). |
| `lynx:schedule:run` | Applies due publishing schedules (the scheduler runs it every minute). |
| `lynx:clean-html --field= --dry-run` | Cleans stored HTML the way a save would. |
| `lynx:search-index --template=` | Rebuilds the search index, for every page or one template's pages. Run it once after updating to 0.1.48, so pages already saved are found by their singular and plural forms. |
| `lynx:sort-keys` | Rebuilds the stored sort values of the fields in `lynx.sort_keys`, after adding one or changing a field's fallback. See [Finding Pages](/basics/selectors#large-sites). |
| `lynx:page-references:rebuild --dry-run` | Compares the index of page references with the stored values and fixes the rows that differ. Saves keep it current; run it after writing field tables outside Lynx's actions. Needs `page_references.manage` when an agent runs it. |
| `lynx:trigram` | Installs PostgreSQL's `pg_trgm` and adds trigram indexes that speed up text selectors. See [Finding Pages](/basics/selectors#large-sites). |

## The admin and accounts

With `lynxcms/admin`.

| Command | Does |
| --- | --- |
| `lynx:superuser --email= --name= --password=` | Creates a superuser's account, or makes the account with that email one. Asks for what the options don't give. Comes with `lynxcms/admin`. |
| `lynx:two-factor:reset {email}` | Turns off a user's two-factor authentication, for someone who lost their phone and their recovery codes. They set it up again when they next open the admin. Comes with `lynxcms/admin`. See [Requiring two-factor authentication](/admin/sign-in#requiring-two-factor-authentication). |
| `lynx:admin-path {path} --random` | Shows the admin's address, or moves the admin to another path, or to a random one, by writing `LYNX_ADMIN_PREFIX` to `.env`. Refuses a path a page uses. Comes with `lynxcms/admin`. See [The admin's address](/admin/#the-admin-s-address). |

## Modules

Each needs its module.

| Command | Does |
| --- | --- |
| `lynx:media:prune --older-than= --dry-run` | Deletes media files that no page, draft or revision uses (the scheduler runs it daily). Needs `lynxcms/media`. |
| `lynx:media:backfill --dry-run` | Adds the media library's rows for files pages saved before the library existed, and records where each file is used, then queues the Media screen's thumbnails. Run it once after updating. Needs `lynxcms/media`. |
| `lynx:media:pull --page=` | Queues downloads from production for the media files this machine lacks (`LYNX_MEDIA_REMOTE`). Needs `lynxcms/media`. |
| `lynx:forms:purge --days=` | Deletes old spam and archived form submissions, and submissions older than their form's retention, with their files. Needs `lynxcms/forms`. |
| `lynx:forms:digest` | Mails the daily summary of new submissions for forms that send one. Scheduled daily at `LYNX_FORMS_DIGEST_AT`. |
| `lynx:forms:export form path` | Writes a form built in the admin as JSON: its title, messages and fields, without recipients. Without a path, prints it. See [Copying a form to another site](/modules/forms#copying-a-form-to-another-site). |
| `lynx:forms:import path --name= --dry-run` | Creates a form from a form export, unpublished and without recipients. |
| `lynx:sitemap --clear --warm` | Lists the sitemap's parts; `--clear` drops the cached files, `--warm` builds them all now. Needs `lynxcms/sitemap`. |
| `lynx:page-cache --clear --prune --warm --stats --compile` | Drops every stored page, drops expired ones (scheduled every minute), stores every public page now, counts them per template, or writes the settings `serve.php` reads. Needs `lynxcms/cache`. |
| `lynx:page-cache:server nginx` | Prints web server rules (nginx, apache or caddy) that send stored pages without PHP. Needs `lynxcms/cache`. |
| `lynx:insights --days= --dry-run` | Writes an insights report: the changes each insight source suggests for the period, for editors to approve. `--dry-run` lists them without storing a report. Scheduled when `LYNX_INSIGHTS_SCHEDULE` is `monthly` or a cron expression. Needs `lynxcms/insights`. |
| `lynx:static --path= --url= --zip` | Exports the site as static files, to host without PHP. See [Static site export](/modules/static-site). Needs `lynxcms/static-site`. |

## AI and MCP

| Command | Does |
| --- | --- |
| `lynx:ask "prompt" --file= --apply` | Asks the agent to change the site. Needs `lynxcms/ai`. |
| `mcp:start lynx` | Starts the MCP server over stdio. Needs `lynxcms/mcp`. |

## Demo content and benchmarks

For trying Lynx and measuring it.

| Command | Does |
| --- | --- |
| `lynx:demo --pages= --languages=` | Builds demo content, for trying Lynx and for benchmarks. |
| `lynx:bench --lang= --runs=` | Measures selector and page loading times. |

## Checking a site

When a page doesn't show what you expect, start with `lynx:doctor`:

```bash
php artisan lynx:doctor
```

It runs a list of checks and prints OK for each that passes, or what it found and how to fix it:

- **Template views:** a template whose pages have URLs but no view of their own. Those pages show in Lynx's plain fallback view.
- **Unused fields:** a field no template uses, directly or inside a repeater's or matrix's items.
- **Orphaned values:** values kept for fields a page's template no longer has. Lynx never deletes them by itself, and `pages.purge_orphans` does.
- **Scheduler:** scheduled publishing more than ten minutes late, which means Laravel's scheduler (the cron entry) is not running.
- **Global middleware:** middleware Lynx runs on every request that could not be added, because the app's HTTP kernel is not Laravel's own. The fix names the line to add in `bootstrap/app.php`.
- **Pages behind routes:** a page whose URL a route of the app or a module answers first, so visitors never see it, such as a page at `/lynx` behind the admin. Rename the page, or move the route; `lynx:admin-path` moves the admin.
- **Two-factor** (with `lynxcms/admin`): the admin requires two-factor authentication, but it can't be set up, because the user model lacks Fortify's `TwoFactorAuthenticatable` or the app's Fortify has the feature off. Nobody is asked for it then.
- **Storage link** (with `lynxcms/media`): the public media disk has no `storage:link`, so images and files are broken links.
- **Running insights** (with `lynxcms/insights`): an approved insight with no progress for `lynx-insights.stuck_minutes` (30), because no queue worker runs its steps or a worker died mid-step.

Warnings are worth a look; errors break something visitors or editors rely on. The command fails (exit code 1) only on an error, so a deploy script can run it after each release and stop on one. `--json` prints the report as JSON, for scripts and AI agents.

A module adds its own checks. A check implements `LynxCms\Core\Doctor\Check`: a key, a label, and a `run()` that returns the findings, empty when all is well. It only reads.

```php
use LynxCms\Core\Doctor\Check;
use LynxCms\Core\Doctor\DoctorChecks;
use LynxCms\Core\Doctor\Finding;
use LynxCms\Core\Doctor\Severity;

final class MailerIsSet implements Check
{
    public function key(): string { return 'mailer'; }

    public function label(): string { return 'Forms can send email'; }

    public function run(): array
    {
        return config('mail.default') === 'log'
            ? [new Finding(Severity::Warning, 'Mail goes to the log.', 'Set MAIL_MAILER in .env.')]
            : [];
    }
}

// In the module's service provider, in boot():
$this->app->make(DoctorChecks::class)->add(MailerIsSet::class);
```
