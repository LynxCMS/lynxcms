---
title: Schema and Content Packages
description: Keep the schema in Git and apply it on deploy, move content between sites, and back it up.
---

# Schema and Content Packages

A Lynx site's database holds two different things: the **schema** (languages, fields, templates and roles), which developers design, and the **content** (pages and their values), which editors write. They travel differently:

- The schema belongs in your repository, like migrations: you change it on your machine, commit it, and apply it on every other environment.
- Content belongs to the site that holds it. When it has to move, such as from staging to production or into a fresh install for a demo, you move it as a **content package**.

For the day to day of developing against a site already in production, see [Working on a Live Site](/deeper/live-site).

## Schema files

Export the schema as YAML, one file per language, field, template and role, in `lynx/schema`:

```bash
php artisan lynx:schema:export
```

Commit the folder. On another machine, apply it:

```bash
php artisan lynx:schema:apply --dry-run   # shows what would change
php artisan lynx:schema:apply             # applies it
```

Applying creates and updates what the files describe, through the same actions as the admin, and is safe to run again: when the database already matches, it changes nothing. It never deletes a field, template or language that is missing from the files unless you add `--force`, because deleting a field deletes its values. Typed in a terminal, `--force` first shows the dry run and asks before applying; from a script or a deploy it applies without asking.

### On production

On production, turn schema editing off, so the schema only changes through the files and nobody's edit is overwritten by the next deploy:

```dotenv
LYNX_SCHEMA_EDITING=false
```

The admin's schema screens become read only, and every action that changes templates, fields or languages refuses people, MCP clients and the agent, including a module that would add a field to a template. Commands still change the schema, so `lynx:schema:apply` and `lynx:install` work.

### Deploying

A deploy script applies Lynx's database changes and the schema after installing the code:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force             # your app's migrations, and Lynx's
php artisan lynx:schema:apply           # the schema files in lynx/schema
php artisan optimize                    # cache config, routes, views and events
```

### How files match the database

Each language, field, template and role in the files carries a uuid, and applying matches items by it, so renaming a field in the admin and exporting again renames it everywhere. That makes schema files a way to keep environments **that share an origin** in step: your machine, staging and production, created from one database or one content package.

A fresh `lynx:install` creates its own default language, home template and `title` field, with uuids the files don't know. Applying files to it later lists those three as missing from the files, and `--force` would delete them. So don't build a new environment by installing and then applying files. Start it from a content package instead, which brings the schema and the pages together (see below), then keep it in step with the files from there.

## Content packages

A content package holds the schema and every page, with each page keyed by its path, so it moves between sites whose page ids differ:

```bash
php artisan lynx:export site.zip
php artisan lynx:import site.zip --with-schema --dry-run
php artisan lynx:import site.zip --with-schema
```

An import creates the pages that are missing and updates the ones that differ, and importing a site's own export changes nothing. A page's own texts (its Texts tab) travel with it. Site texts edited in the admin, those every page shares, are not in packages or schema files yet: their defaults are in your views, so set the wording there, or enter the edits again on the new site. `--prune` moves pages the package doesn't have to the trash. In a terminal, `--prune` first counts the pages it would trash and asks before importing, and `lynx:import` without a path offers the backups from `lynx:backup`, newest first. Drafts and the trash are left out of packages.

With the media package installed, `lynx:export --with-files` and `lynx:backup` also put the images and files the pages use in a `files` folder. Without `--with-files`, an export leaves them out, as copying a large site's media can take long; the values still name them. An import stores the files with the page they land on, and reuses a file the page already has with the same name and contents.

This is also how to start a new environment, such as a new staging server or a developer's machine. Migrate, import a package exported from an existing environment with `--with-schema`, and only then run `lynx:install` to make your user a superuser:

```bash
php artisan migrate --force
php artisan lynx:import site.zip --with-schema
php artisan lynx:install --user=ada@example.com
```

The import brings languages, fields and templates first, then the pages, then the roles, whose grants may name branches of those pages. It all succeeds or nothing is written. Running `lynx:install` afterwards finds the default language, the home page and the roles already there and adds nothing to the schema, so the new environment shares the source's uuids and schema files keep it in step. Users are not in packages, which is why the last step names one: an account of that environment, by email or id. Without `--user`, it offers to create a superuser.

## Backups

```bash
php artisan lynx:backup
```

`lynx:backup` writes a timestamped content package to `storage/app/lynx/backups`, and keeps the newest 14 (`LYNX_BACKUPS_PATH`, `LYNX_BACKUPS_KEEP`). Set `LYNX_BACKUPS_SCHEDULE` to `daily` or `hourly` to run it from the [scheduler](/getting-started/installation#the-scheduler). Restore one with `lynx:import <zip> --with-schema --prune`.

> [!WARNING]
> Content packages are not database backups. The activity log, revisions, users and your app's own tables are not in them, so back up the database as well. The [Backups](/modules/backups) module does it every day.
