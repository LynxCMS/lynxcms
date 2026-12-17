---
title: The admin
description: The Livewire admin, its screens and how to theme it.
order: 6
---

# The admin

`lynxcms/admin` adds an admin at `/lynx` (or [another path](#the-admin-s-address)) where editors work without technical knowledge: a page tree they drag to reorder, a page editor laid out per template with a tab per language, drafts, scheduling, history and a trash. It is built with Livewire 4 and [Laravel Fortify](https://laravel.com/docs/fortify) (Laravel's sign-in package), and it is optional: a site can run on `lynxcms/core` alone and manage content from code, files or AI tools (see the [introduction](/getting-started/introduction#running-without-the-admin)).

<video src="/img/admin/admin-tour.mp4" controls muted playsinline preload="metadata" poster="/img/admin/admin-tour-poster.jpg" style="width: 100%; aspect-ratio: 16 / 10; border-radius: 8px;" aria-label="A short tour of the admin: the home screen, the page tree, and the page editor with its tabs and search"></video>

| Screen | Does | Needs |
| --- | --- | --- |
| Home | A welcome with buttons for common tasks, stats, pages with a draft, the next scheduled changes, the pages changed last, and what modules add (new form submissions). | signed in |
| Pages | The page tree: expand, page, drag to sort or move, quick actions (publish, hide, duplicate, trash), and a Details view with each page's languages, status and last change. | `pages.view` |
| Page editor | Fields per language, settings, drafts, history, schedule. | `pages.edit` |
| Media | The media library: folders, a grid or a list, search, filters, uploads, and each file's details, uses and deletion. | `media.view` |
| Menus | The menu builder. | `menus.manage` |
| SEO | SEO fields per template, structured data, an audit of titles and descriptions, the site settings. | `seo.manage` |
| Sitemap | URLs per file, grouping, templates left out, the parts and their cache. | `sitemap.manage` |
| Templates, Fields | The schema. | `schema.manage` |
| Languages | Add, edit and delete languages; tab labels. | `schema.manage` |
| Roles, Users | Roles, their grants and who holds them; invitations. | superuser |
| Account security | Password, two-factor authentication and passkeys. | signed in |

![The admin's Home screen: a welcome, buttons for common tasks, stats, what needs attention, and recent changes](/img/admin/admin-home.png)

**Needs attention** lists what waits for someone, most urgent first: scheduled changes that failed or did not happen on time, new form submissions, open insights, and drafts. It shows three of each and links to the rest. A scheduled change counts as late after five minutes. Many late ones usually mean that the server does not run Laravel's scheduler, which [scheduled publishing](/basics/publishing#scheduled-publishing) needs.

The admin opens on its **Home** screen. It welcomes the user with the date and buttons for common tasks (**New page** under the home page, **Edit site texts** when the templates declare any, and **Edit menus** with the menus module), then shows stats: how many pages there are, how many are not published and, on a site with several languages, how many languages. Below them it lists the pages with a draft, the next scheduled changes (one line for the same change in several languages) and the pages changed last, each with its latest change and who made it. Every list holds only pages the user may view, outside the trash. Each list's heading opens the full list, and when a list has more than it shows, **See all** does too: the page tree's filter for them (`/lynx/pages?filter=drafts`, `filter=scheduled`). With the forms module, a panel lists the newest unread submissions, and a stat counts the last 30 days', for those who may see them.

![The page tree, with the site's sections as folders and how many pages each holds](/img/admin/admin-page-tree.png)

The page tree shows titles by default. Its **Details** view adds, beside each title, the page's state in every language (the same marks as the editor's language tabs: its own title, another language's title, or not published there), its status and its last change. Each user's choice lasts for the session. Above it, filters list the pages with **Draft changes**, the **Scheduled** ones, and those **Not in** each other language, each with its count and a hint on hover saying what it finds. A filter shows its pages in one list, most recently changed first, each saying which page it sits under. The filters are [selectors](/basics/selectors#status) (`has_draft=1`, `has_schedule=1`, `language!=pt`), so your code can ask the same questions.

![The page editor on a product page: its fields, their languages, and the Save and Publish buttons](/img/admin/admin-page-editor.png)

The page editor puts each field's label above its input, and beside the fields a panel shows whether the page is published or has a draft, how much of it each language has its own text for, and its latest activity (the Settings tab has all of it). Templates that lay out their own sidebar keep it instead of the panel.

The editor saves with **Save**: on a published page the changes go live at once, an unpublished page stays unpublished, and while a draft waits the changes go into the draft. **Publish** shows beside it when there is something to publish. On an unpublished page it saves the page and publishes it. While a draft waits, it publishes the draft with any edit not saved yet. The menu beside the last button saves or publishes and then leaves the editor: **exit** goes back to the page tree, **view** opens the page on the site, **add new** opens the New page screen under the same parent, and **edit next** opens the next page in the tree's order. On a published page the menu also has **Save as draft**, which starts a draft. Cmd or Ctrl+S does what **Save** does. Editors without `pages.publish` see only **Save**.

While a form has changes nobody saved, a bar at the bottom of the screen says so. It shows on the page editor, its Settings and Texts tabs, and the screens for fields, templates, languages, roles, branding and the not found page. Modules show it too: the page cache rules, the Turnstile keys and a submission's notes in Forms, the menu editor, SEO schemas, the sitemap settings and the backup settings. **Discard** loads the screen again as it is stored. The bar's other button repeats the screen's own save button, with its label, such as **Save** or **Publish**. Screens that save each part with its own button, such as a template's, have only **Discard** in the bar. Leaving the screen with changes, by a link or by closing the tab, asks first. To hide the bar, set `LYNX_ADMIN_UNSAVED_BAR=false`; leaving still asks first.

A change that applies as soon as you tick or pick it shows a notice saying what changed, such as "Page unpublished": a page's status in the page tree, the Children tab or the Settings tab, and a template's SEO fields on the SEO screen.

A page with children also has a **Children** tab. It lists them in their order with their template, status and last change, and you can search them by title, show only the published, unpublished or hidden ones, and drag them into a new order (with the search and filter cleared), or put them all in order at once with **Sort all by**: title, A to Z or Z to A, newest or oldest first, or most recently changed or published first. Each row can be published or unpublished, hidden or shown, moved to the trash, or opened, and ticking several rows changes them all at once. **Move to…** moves the ticked pages, with the pages below them, under another parent you search for; their old URLs keep working as redirects. The search offers only pages whose templates can take every ticked page. A page the new parent still cannot take (a child there already has its name, say) stays where it is, and the notice says why. A row with children of its own links to its Children tab, and **Add child page** opens the New page screen under this page. Every change goes through the same actions as the page tree, so each user can only change the pages their roles allow.

The **References** tab lists the pages that reference the page in a page field, 50 at a time, with their template and parent. Beside each one, a link names the field (and the repeater or matrix item) that holds the reference and opens that page's editor there. It shows only pages you may view, and loads when you open it.

An address such as `/lynx/pages/42/edit?field=sections&item=01J…&lang=pt` opens the editor at one field: on its tab, in that language, scrolled to the field or the item. `LynxCms\Admin\Editor\FieldAddress::url($page, 'sections', item: $key, language: 'pt')` builds it through the admin's route, so a site can link "Edit this" to the right place. A field the template does not have, or a page the person may not edit, opens the editor as usual.

Superusers also see developer details in the page editor: the template's name, each field's type, and on the Texts tab each string's key and the view that declares it. Other users see only the labels.

## Page references

**Settings > Page references** reports on how pages link to each other through page fields and menus. It reads the index of page references that Lynx keeps as pages are saved, and each report lists only the pages you may view.

- **Broken links** lists page fields that point at a page that was deleted, is in the trash, or is unpublished. Visitors don't see these links. Each row links to the field (and the repeater or matrix item) that holds the reference.
- **Not linked** lists pages that no page field or menu links to. Visitors reach them only through lists, search, or their address. The home page, the trash, and pages a module manages, such as menus, are left out.
- **Most linked** lists the 20 pages linked from the most pages, with how many.

Broken links and Not linked show 50 pages at a time.

Users whose role has **Rebuild the index of page references** (`page_references.manage`) also see the index's health. **Check index** runs the rebuild as a [dry run](/deeper/actions-and-hooks#dry-runs) and says how many pages' rows differ from their stored values. **Rebuild index** runs `page_references.rebuild` on the queue, as the user who asked, so a large site's rebuild does not hold up the admin. With the `sync` queue it runs at once. Saves keep the index current, so it only falls behind when something writes field tables outside Lynx's actions.

## Search

The box in the top bar (Cmd or Ctrl+K) finds pages. Plain text searches titles and the fields templates mark searchable (see [Search](/basics/templates-and-fields#making-fields-searchable)), matching word beginnings in any order, and singular and plural forms in Portuguese, English, French, Spanish, Italian, German and Dutch. **Settings › Search index** shows what the index holds and rebuilds it. Anything with an operator (`=`, `<`, `>`) runs as a [selector](/basics/selectors), the same one `lynx()->pages->find()` takes:

```
template=course, price>100, sort=-modified
```

Hidden and unpublished pages are included unless the selector sets `include=`. It shows 10 results unless the selector sets `limit=` (50 at most), and only pages the user may view. A selector that cannot run shows why.

The icon at the right of the top bar opens the site in a new tab. In the page editor it opens the page being edited.

## Keyboard shortcuts

Press `?` anywhere in the admin to list the shortcuts, or choose **Keyboard shortcuts** in the user menu. They work outside text fields, so typing a `g` into a title never sends anyone away.

| Keys | Does |
| --- | --- |
| Cmd or Ctrl+K, or `/` | Search pages |
| `?` | Show the list of shortcuts |
| `g` then `h`, `p`, `s`, `f` or `t` | Go to Home, Pages, Site texts, Fields or Templates |
| `g` then `l`, `m` or `i` | Go to Media, Menus or Forms, with those modules |
| Cmd or Ctrl+S | Save, in the page editor |
| `[` and `]` | The previous and next tab, in the page editor |

The list names only the screens the user may open.

- [Sign-in and accounts](/admin/sign-in)
- [Roles and permissions](/admin/permissions)
- [Extending the admin](/admin/extending)

## The admin's address

The admin lives at `/lynx` until you choose another path. A site about lynxes needs `/lynx` for a page of its own, and some teams prefer an address that nobody finds by trying `/admin` or `/lynx`. `lynx:admin-path` shows the address and moves the admin:

```bash
php artisan lynx:admin-path            # where the admin is now
php artisan lynx:admin-path admin      # move it to /admin
php artisan lynx:admin-path team/cms   # paths can have several segments
php artisan lynx:admin-path --random   # a path of 20 random letters and digits
```

The command writes `LYNX_ADMIN_PREFIX` to `.env`, as `key:generate` writes `APP_KEY`, so you can also set it by hand on a server. A path holds lowercase letters, digits, `-` and `_`, with `/` between segments. It can't be empty, since the admin's screens would then take over the site's own URLs. Every admin screen, the sign-in, the links in invitation emails and the redirects after signing in and out move with it. Bookmarks to the old address stop working. When the configuration is cached, run `php artisan config:cache` again for the new path to take effect.

The command refuses a path a page already uses, in any language, and names the page. Pages are served after every other route, so a page at the admin's path would be hidden from visitors. `lynx:doctor` warns about any page hidden that way, by the admin or by a route of your app (see [Checking a site](/reference/artisan#checking-a-site)).

A random path keeps the admin out of reach of scripts that try common addresses. Anyone who learns it still meets the sign-in, so keep two-factor authentication on for editors. And when your app protects routes of its own with Laravel's `auth` middleware, guests who open them are sent to the admin's sign-in, which shows its address: send them to a sign-in of your own instead (see [Who signs users in](/admin/sign-in#who-signs-users-in)).

## The admin's language

Each editor can read the admin in their own language: open the menu with your name in the sidebar and pick one under **Language**. The admin remembers the choice for that account. It changes the admin's wording and the labels of fields and templates, so a Portuguese editor can work on an English site. Pages are still read and saved in the site's languages. Lynx ships English, Portuguese and Spanish (Spain).

Editors who haven't chosen see the default. Set it with an environment variable, or leave it empty to use the app's locale:

```ini
LYNX_ADMIN_LOCALE=pt
```

To offer another language, list it in `config/lynx-admin.php`, with its name in that language, and add its files in `lang/vendor/lynx-admin/{code}`. Copy the English ones from `vendor/lynxcms/admin/lang/en`. A line you leave out shows in the app's fallback language (`APP_FALLBACK_LOCALE`), or in English when Lynx has no text in that language either.

```php
'locales' => [
    'en' => 'English',
    'pt' => 'Português',
    'fr' => 'Français',
],
```

Messages about refused saves come from `lang/vendor/lynx` (the core's files) and from Laravel's own `lang/{code}/validation.php`, which Laravel ships in English only.

Each module has a folder of its own, such as `lang/vendor/lynx-forms`. The same folders change a line of Lynx's wording: `lang/vendor/lynx-admin/en/auth.php` holding only the lines you want to reword. With a single language in `locales`, the menu leaves the choice out.

### Labels in another language

Labels, descriptions, and notes of your fields and templates show in the editor's language when they are [given in it](/basics/templates-and-fields#labels-descriptions-and-notes). A label's languages are the site's languages. For an editor who reads another one, such as Estonian on an English site, translate them in `lang/et/lynx-schema.php`. Each key is the label's text in the site's default language:

```php
// lang/et/lynx-schema.php
return [
    'Published on' => 'Avaldatud',
    'Summary' => 'Kokkuvõte',
];
```

A label without a translation shows as it does on the site. When you reword a label, change its key here too.

## Look and feel

The admin is built on BlatUI components. Change its look without rebuilding anything in `config/lynx-admin.php`:

```php
'theme' => 'system', // light, dark or system
'appearance' => [
    'base' => 'stone', 'theme' => 'cyan', 'radius' => '0.3', 'font' => 'geist',
    'heading_font' => 'sans', 'shadow' => 'none', 'spacing' => 'default', 'tracking' => 'wide',
],
'stylesheets' => [], // extra CSS that redefines BlatUI tokens
```

Each option also has an environment variable (`LYNX_ADMIN_ACCENT`, `LYNX_ADMIN_RADIUS` and so on).

### The site's name, logo and colors

Superusers give the admin the site's own look under **Settings > General**: a name, a logo (PNG, JPEG, WebP or SVG, up to 1 MB) and two colors, the sign-in screens' background and an accent for buttons, links and focus rings. The sign-in, password reset, two-factor and invitation screens show them, and so does the top of the sidebar, where a collapsed sidebar shows the name's initial instead of a wide logo. The name also ends every browser tab's title. A preview shows the sign-in card as the fields are filled in, in light and in dark mode.

For editors who work in dark mode, the **Dark mode** part of the form takes a logo, a background and an accent of their own, such as a white version of a dark logo. Each is optional: dark mode shows the light one until it is set, except the accent, which dark mode lightens just enough to read on its dark background (4.5:1). Text on the background and on accent buttons is white or near black, whichever reads better on the color, in both modes.

Until the site has a name or a logo of its own, the admin wears Lynx's: the Lynx mark beside the name, and the Lynx icon in browser tabs. Setting a name or a logo replaces both, so a client never sees Lynx's brand in their admin. Without a logo, the name's initial takes the mark's place, and tabs show the site's own `/favicon.ico`. An accent or a background alone keeps the Lynx mark.

The defaults come from `config/lynx-admin.php`, so a developer can ship them with the site:

```php
'branding' => [
    'name' => 'Castor & Otters',
    'logo' => '/images/logo.svg', // a URL or a path below public/
    'background' => '#f3eee4',
    'accent' => '#1f5a69',
    'logo_dark' => '/images/logo-white.svg', // optional, for dark mode
    'background_dark' => '#14232a',
    'accent_dark' => '#7cc4d4',
],
```

What a superuser saves wins over the config; an empty field goes back to it. Uploaded logos are kept in private storage and served by the admin, so no `storage:link` is needed; an uploaded SVG is served sandboxed, so it cannot run scripts. The same settings can be changed with the `admin.branding` action, from code or an agent. The call works anywhere in the app:

```php
use LynxCms\Admin\Branding\SaveBranding;

lynx()->run(SaveBranding::class, ['name' => 'Castor & Otters', 'accent' => '#1f5a69', 'accent_dark' => '#7cc4d4']);
```

`theme` is the default. Each user can pick light, dark or system in the user menu at the bottom of the sidebar, which is remembered in that browser. The same menu links to the account's security settings.

On a site with more than one language, the same menu has **Translation hints**. Each language tab already marks a field's state (filled for its own text, light when it shows another language's, an outline when empty); with hints on, a sentence under the field also says which language visitors see instead.

With `LYNX_SCHEMA_EDITING=false`, the schema screens are read only, for sites whose schema comes from [schema files](/deeper/schema-and-content#on-production).

### The sidebar

People whose role has **Arrange the admin's sidebar for everyone** (`sidebar.manage`) put the sidebar in the site's own order under **Settings > Sidebar**. Superusers always can. Each link has a handle to drag it by, buttons to move it up and down, a list to choose its section, and a button to hide or show it. **Add section** makes a section of your own, such as "Daily work". Click a section's heading to close it, which makes sections quicker to move past one another; your browser remembers which ones you closed. One arrangement applies to everyone, and each person still sees only the links their role allows.

![The Sidebar screen: links and sections with their move, section and hide controls](/img/admin/admin-sidebar.png)

Hiding a link only takes it out of the sidebar and the keyboard shortcuts. Its screen still opens by its address, so use [roles](/admin/permissions) to decide who may open it. When you install a module later, its link appears in its usual section. **Restore the default** brings back the order the code gives.

From code, name each link by its route:

```php
use LynxCms\Admin\Sidebar\SaveSidebar;

lynx()->run(SaveSidebar::class, [
    'entries' => [
        ['item' => 'lynx.admin.home'],
        ['group' => 'daily-work', 'label' => 'Daily work', 'items' => ['lynx.admin.pages', 'lynx.admin.menus']],
    ],
    'hidden' => ['lynx.admin.page-references'],
]);
```

Links you leave out of `entries` keep their own section, after the ones you name.
