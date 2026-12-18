---
title: Publishing
description: Page statuses, drafts, revisions, scheduled publishing, the trash, old URLs and edit locks.
---

# Publishing

Editors rarely change a live page in one step. Lynx gives them statuses that take a page offline or out of lists, drafts that wait for review, revisions to compare and restore, publishing on a schedule, and a trash to recover from mistakes.

Each of these is an [action](/getting-started/concepts#actions), so it checks the user's permissions, can run as a dry run, and shows up in the activity log, whether an editor clicks a button or your code calls it. The code on this page works anywhere in your app: Tinker, a seeder, a controller, a queued job.

## Page status

A page's status flags change how visitors and editors see it:

| Status | Effect |
| --- | --- |
| `unpublished` | The page and every page below it return 404 and leave lists. Signed in users who may view the page in the admin still see it, with a bar saying it is not published. |
| `hidden` | Reachable by its URL, but left out of lists, menus and searches. Pages below it are not affected. |
| `locked` | Can't be saved, moved, sorted, translated, switched to another template or deleted until it is unlocked. |
| `unique` | No other page anywhere may use its default language URL name. |
| `system` | Needed by Lynx or a module: it can't be deleted, moved or switched to another template, but its values can be edited. |

Editors set them in the page's **Settings** tab. In code, each common flag has a pair of methods, which take a page, its id or its path:

```php
lynx()->pages->publish('/news/launch');
lynx()->pages->unpublish('/news/launch');
lynx()->pages->hide('/news/launch');
lynx()->pages->unhide('/news/launch');
lynx()->pages->lock('/news/launch');
lynx()->pages->unlock('/news/launch');
```

`setStatus()` changes several flags at once, and the `unique` flag:

```php
lynx()->pages->setStatus('/news/launch', add: ['hidden', 'unique'], remove: ['unpublished']);
```

### Publishing in a language

A page is published in a language once it has a URL name in that language. Editors give it one in the page's **Settings** tab, where they can also take a page offline in a single language. Until a page has a name in a language, links to it in that language point to its default language URL. See [Languages](/basics/languages#urls).

## Drafts

A draft holds changes that are not live yet, so an editor can prepare an update and publish it later, or have someone review it. A page has at most one draft, shared by every editor, holding field values and the page's own [editable texts](/basics/views#editable-template-wide-or-site-wide-texts).

In the page editor, editors choose to save their changes as a draft, and publish it when it is ready. In code:

```php
lynx()->pages->saveDraft('/about', ['title' => ['en' => 'About us', 'pt' => 'Sobre nós']]);
lynx()->pages->publishDraft('/about');
lynx()->pages->discardDraft('/about');
```

### Live changes while a draft waits

The live page can change while its draft waits: someone fixes a typo, or an import updates a price. Publishing the draft writes only the values and texts the draft changed, so those live changes stay.

Each language of a field counts on its own. In a [repeater or matrix](/basics/field-types), each item counts on its own too, down to its fields, so one person can rework the hero section in the draft while another fixes a heading further down the live page. Items added on either side are kept, and the order of the side that moved items wins.

When the draft and the live page changed the same value in different ways, Lynx can't tell which one is right. Publishing then stops, changes nothing, and names each value with its language, such as `sections › hero 1 › heading (en)`. Both moving the items of one field into different orders counts as well. The page editor lists them with two choices:

- **Keep live values** copies the live page's side of each one into the draft and keeps the draft's other changes. Publish the draft again to make the rest of it live.
- **Publish draft anyway** replaces them with the draft's values. The page's history keeps the live values in a revision.

In code, `publishDraft()` throws a `ValidationException` under the key `conflict`, and `overwrite: true` publishes the draft's values over the live ones:

```php
lynx()->pages->publishDraft('/about', overwrite: true);
```

A draft started before Lynx 0.1.69 compares against the newest revision of the live page from before the draft began. When there is none, publishing replaces every value, as earlier versions did.

Two people can also save the same draft, for example in two browser tabs. The page editor sends the draft's revision with each save, and a save over a newer one is refused. Through the API or MCP tools, pass `expected_revision` to `pages.save_draft`: the revision of the draft you loaded, or 0 when the page had no draft.

### Previews

Signed-in editors preview a draft at the page's URL with `?preview=draft`. Previews then stay on for the rest of their session, so links and the language switcher keep showing drafts, until `?preview=live` turns them off. A bar at the bottom of the page says which version they are looking at, and previews are never cached or shown to search engines. Your templates need no changes for any of it.

## Revisions

Every save that changes a page's values or texts keeps a **revision**, and the newest 50 per page are kept (`LYNX_REVISIONS_KEEP`). The page editor's **History** lists them, compares one with the current page, and restores it. Restoring is a new save, so it can be undone too.

When two people edit the same page, the second save could overwrite the first. The admin prevents that with [edit locks](#edit-locks). When you save through the API or MCP tools, pass the revision you loaded as `expected_revision`: a save that someone else made in between makes yours fail instead of being overwritten.

The same check guards the page editor, for example when one person has the page open in two tabs. A refused save keeps the edits in the form, and the editor offers **Reload and keep my edits**. The form then loads the latest version and merges your edits into it, item by item in repeaters and matrices. Where you and someone else changed the same value, yours is kept and the editor names the field. **Review changes** shows the saved values beside yours before you save. **Reload and discard my edits** loads the latest version without them.

## Scheduled publishing

Pages can publish or unpublish themselves at a set time, in one language or in all of them:

```php
lynx()->pages->schedule('/news/launch', 'en', publishAt: now()->addDay());
lynx()->pages->schedule('/news/launch', 'en', unpublishAt: now()->addMonth());
lynx()->pages->schedule('/news/launch', '*', publishAt: now()->addDay()); // every language
```

With `'*'`, Lynx checks every language first, so a time that one language can't take changes nothing. In the page's **Settings** tab, one row sets every language; editors tick "Different times per language" to set each one.

A draft can go live at a set time too, so a rearranged home page appears on Monday morning without anyone pressing **Publish**. A draft belongs to the whole page, so this time is for every language:

```php
lynx()->pages->saveDraft('/', ['sections' => $mondaySections]);
lynx()->pages->schedule('/', publishDraftAt: now()->next('Monday')->setTime(9, 0));
```

The draft is published as it is at that time, with any changes made after scheduling it. When the live page changed a value the draft also changed (see [Live changes while a draft waits](#live-changes-while-a-draft-waits)), the scheduled publish fails and says which values. The admin's home screen lists it under **Needs attention**. Publishing or discarding the draft by hand cancels the time. Scheduling it needs permission to edit the page as well as to publish it. In the page's **Settings** tab, the field **Publish the draft at** appears while the page has a draft, and the editor's header says when the draft goes live.

The command `lynx:schedule:run` applies the times that are due. Laravel's scheduler runs it every minute, so the server needs the [scheduler's cron entry](/getting-started/installation#the-scheduler). Each page it changes gets an entry in that page's activity, saying what happened and in which language.

## Duplicating a page

Editors copy a page with **Duplicate** in the page tree's row menu, or in the page's **Settings** tab. The copy has the page's content in every language and starts unpublished, so nobody sees it until it is ready. It goes next to the original, named `name-copy` (then `name-copy-2`), and opens in the editor. Its title starts with **[Copy]**, in the editor's admin language, so nobody mistakes it for the original in the tree; remove it when you rename the page.

```php
$copy = lynx()->pages->duplicate('/courses/delivery/');
$copy = lynx()->pages->duplicate('/courses/delivery/', children: true);
$copy = lynx()->pages->duplicate('/courses/delivery/', parent: '/archive/');
$copy = lynx()->pages->duplicate('/courses/delivery/', titlePrefix: '[Copy]');
```

With `children: true` the pages below it are copied too, and a page reference from one copied page to another points at the copy. A page table keeps only items that were copied with it, so the original's items never belong to the copy. Images and files are stored again in the copy's own folder: deleting the original leaves the copy whole. Under another parent, the copy keeps the original's name when it is free there. In code the title stays as it was unless you pass `titlePrefix`; the pages below keep their titles either way.

The action is `pages.duplicate`. It creates each page with `pages.save`, so it needs `pages.create` where the copies go, and the template's rules apply (a singleton template refuses a second page).

## The trash

In the page tree, editors move a page, with every page below it, to the **trash**. Trashed pages leave the site, and editors can restore them to their place, or under another parent, or delete them for good from the trash.

```php
lynx()->pages->trash('/news/old');
lynx()->pages->restore('/news/old');
lynx()->pages->emptyTrash();
```

Before a page goes to the trash, or is deleted for good, the confirmation lists the pages elsewhere that reference it or a page below it in a page field. Visitors stop seeing those references, so editors can fix them first. The page tree, the Children tab, and Page Finder all show this list, which `lynx()->pages->backlinks($page, branch: true)` returns (see [the page field](/basics/field-types#page)). In code, a dry run of `trash()` or `delete()` lists their ids under `referenced_by` in the change for the page, and the activity log keeps them.

Trashed pages have no URL, so code that reacts to a page by its id, such as a listener on `PageSaved`, asks whether the page is in the trash with `lynx()->pages->inTrash($page)`, which takes the page or its id and counts pages below a trashed page too.

`lynx()->pages->delete()` removes a page and its children for good, without the trash. Prefer the trash, which editors can undo.

## Old URLs

When an editor renames or moves a page, its old URLs keep working: they redirect to the new address, in every language. Editors can remove an old URL in the page's **Settings** tab, and the `redirects.delete` action does the same in code. A page's current URL can't be removed.

## Edit locks

When an editor opens a page in the admin, they hold a lock on it for two minutes (`LYNX_EDIT_LOCK_SECONDS`), renewed while the page stays open. Anyone else can view the page, but their changes are refused until it is free, so two editors never overwrite each other. Superusers can take a lock over.
