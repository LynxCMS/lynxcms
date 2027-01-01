---
title: Release Notes
description: What changed in each Lynx release.
order: 1
---

# Release Notes

Every `lynxcms/*` package shares one version number, and only classes marked `@api` are public API. The [upgrade guide](/prologue/upgrade) lists what to do between releases.

## 0.1.71

Released January 1, 2027. A security release: Lynx's packages require releases that fix published advisories, among them remote code execution in Livewire. No database changes. Run `composer update`, as the [upgrade guide](/prologue/upgrade#from-0-1-70-to-0-1-71) says.

### Security

Lynx's packages now require releases that fix published advisories, so `composer update` can't keep an affected version. Run `composer update` after upgrading.

- `livewire/livewire` 4.4.14: remote code execution through paginated components (critical).
- `laravel/fortify` 1.45: a sign-in throttle bypass.
- `league/commonmark` 2.12: two denial of service advisories.
- `symfony/html-sanitizer` 8.1.15 or 8.2.2: several advisories of December 16.
- `wnx/laravel-backup-restore` 2.1.2, in the backups module: a crafted PostgreSQL dump could run commands on restore.

Laravel's own dependencies had advisories too (Symfony's HTTP, mail and routing components, Guzzle, Carbon). Lynx doesn't require them directly, and Composer refuses affected versions by default, so `composer update` installs the fixes.

## 0.1.70

Released December 18, 2026. A home screen stat can show a detail line under its number. No database changes, and nothing to change when upgrading.

- `HomeScreen::stat()` takes `detail`, a short line under the number, such as a change from the week before. Before, a stat that put a change after its number could wrap at phone width.

## 0.1.69

Released December 18, 2026. Publishing a draft keeps changes made to the live page meanwhile, and the page editor keeps unsaved edits through a conflict (ADR-0171). No database changes. Code that publishes drafts or builds `SaveDraft` and `PublishDraft` with `new` reads the [upgrade guide](/prologue/upgrade#from-0-1-68-to-0-1-69).

### Changed

- **Drafts keep live changes** (ADR-0171). Publishing a draft writes only the values and texts the draft changed, so changes made to the live page since the draft started stay. Repeaters and matrices merge item by item, so edits to different sections of a page don't conflict. When both changed a value differently, the publish stops and names it. The page editor then offers **Keep live values** and **Publish draft anyway**, and `publishDraft()` takes `overwrite: true`. A scheduled draft publish fails with the reason instead of overwriting. See [Live changes while a draft waits](/basics/publishing#live-changes-while-a-draft-waits).
- `pages.save_draft` takes `expected_revision`, and the page editor sends it, so a draft save from another tab no longer overwrites a newer one.
- After a refused save, the page editor's **Reload and keep my edits** loads the latest version, merges the unsaved edits into it, and names the fields where they replaced someone else's change. Before, reloading dropped the edits.

### Breaking changes

- The constructors of `LynxCms\Core\Actions\Pages\SaveDraft` and `PublishDraft` take other services. Only code that constructs these actions with `new` is affected: run them with `lynx()->run()`, or get them from the container with `app()`.

## 0.1.68

Released December 18, 2026. Adds **Settings > Sidebar** to arrange the admin's links (ADR-0169), and a calmer home screen with one **Needs attention** list (ADR-0170). No database changes. Apps that arrange or override the home screen read the [upgrade guide](/prologue/upgrade#from-0-1-67-to-0-1-68).

- **Sidebar arrangement** (ADR-0169). **Settings > Sidebar** sets the order of the admin's links, moves them between sections, adds sections of the site's own, and hides links, for everyone. It needs the new `sidebar.manage` permission, which superusers have. The `admin.sidebar` action does the same from code, the agent and MCP clients. See [The sidebar](/admin/#the-sidebar).
- A link inside a sidebar section shows its count, as links outside sections do.
- The admin's home screen has a **See insights** button while the insights module is installed, for people who may view insights.

### Changed

- **A calmer home screen** (ADR-0170). **Needs attention** is one list of late or failed schedules, new form submissions, open insights, and drafts, in place of a panel for each. **Coming up** shows only while something is scheduled, and the stats are one ruled strip. Apps and modules add to the list with `HomeScreen::attention()`. See [The home screen](/admin/extending#the-home-screen) and the [upgrade guide](/prologue/upgrade).
- The home screen no longer counts the languages or the open insights in its stats.
- The admin links to **Site texts**, in the sidebar and on the home screen, only while a template declares a site text. Before, the links could open an empty screen.

## 0.1.67

Released December 16, 2026. Adds an `audio` field type, and posters, captions and transcripts on media library files (ADR-0167). `lynx:media:prune` keeps the thumbnails of videos from other sites, which 0.1.66 deleted. Run `php artisan lynx:migrate`, as the [upgrade guide](/prologue/upgrade#from-0-1-66-to-0-1-67) says.

- **Posters, captions and transcripts in the library** (ADR-0167). A library video keeps a poster and captions per language, and a library audio file a transcript per language, set in its details on the **Media library** screen or with `media.update`. Pages read them while they have none of their own. Run `php artisan lynx:migrate`: `lynx_media` gains `poster_id`, and `lynx_media_texts` gains `captions` and `transcript`. See [Posters and captions in the library](/basics/images-and-files#posters-and-captions-in-the-library).
- **Audio** (ADR-0167). The new `audio` field type holds audio files, each with a transcript per language. `<x-lynx-audio>` shows the player and the transcript in a `<details>` element below it. The page editor plays a file from its card and marks one without a transcript. See [Audio](/basics/images-and-files#audio).

### Fixed

- `@lynxCsrf` no longer fails on a page rendered without a session, such as the 404 page of a route outside the `web` middleware group. It prints an empty token there.
- `lynx:media:prune` no longer deletes the stored thumbnails of videos from other sites, and a page whose thumbnail file is gone renders and queues the download again. Before, it answered with a 500 (#335).
- `lynx:migrate` on a site that has just installed the [Backups](/modules/backups) module makes its backup and goes on. Before, it stopped with "no such table", as it recorded the backup before its table existed (#334).

### Breaking changes

- The constructor of `LynxCms\Media\Actions\UpdateMedia` takes a `LibraryAvDetails` as its second argument, before `LibraryFolders` and `MediaAccess`. Only code that constructs the action with `new` is affected: run it with `lynx()->run(UpdateMedia::class, ...)`, or get it from the container with `app()`.

## 0.1.66

Released December 11, 2026. Adds the media library, a `videos` field type, videos from other sites and alt text for images (ADR-0160 to ADR-0168). Images and files fields can give each file fields of their own, such as a caption or a copyright. Run `php artisan lynx:migrate`, then `php artisan lynx:media:backfill` once, as the [upgrade guide](/prologue/upgrade#from-0-1-65-to-0-1-66) says.

- **Alt text.** Each image has alt text per language, apart from its description. `Pageimage::alt()` returns it in the current language with fallback, or the description for images saved without it. `<x-lynx-image>` prints it. See [Showing images](/basics/images-and-files#showing-images).
- **Decorative.** A switch in an image's details. A decorative image gets `alt=""` and `isDecorative()` returns true.
- **Fields of each file.** The `fields` setting of an `images` or `files` field lists existing fields, as a repeater's does. Editors fill them in each file's details, templates read them as `$image->caption` or `$image->get('copyright')`, and selectors find them (`gallery.copyright=Reuters`). The field form has a **Fields of each file** tab. See [Fields of each file](/basics/images-and-files#fields-of-each-file).
- **`<x-lynx-image figure>`** wraps the image in a `<figure>` with the file's caption and copyright fields in its `<figcaption>`.
- Clearing a description, tags or a language in a file's details now clears it. Before, the stored value stayed.
- **Media library data** (ADR-0161 to ADR-0163, ADR-0165). Files have rows in new `lynx_media` tables, with where each one is used, kept current as pages save. `media.store` without a page uploads to the library, and `media.update`, `media.delete`, `media.folders.save` and `media.folders.delete` manage it, under the new `media.view`, `media.upload`, `media.manage` and `media.delete` permissions. A deleted page's images, video and audio now stay in the library instead of being deleted with it. Its documents go with it, as before. Run `php artisan migrate`, then `php artisan lynx:media:backfill` once. See [Media library](/basics/images-and-files#media-library). The admin's **Media library** screen lists the library, with folders, search, filters, uploads and each file's details (`g` then `l`).
- **Choose from library** beside each upload zone of an images or files field adds library files, and files of other pages the editor may view, to the field (ADR-0162, ADR-0163). `pages.save` accepts them and reads their facts from the library. A page reads a library file's alt text, description, tags, focus point and Decorative switch from its own value first, then from the library. An images field stores a focus point only once an editor sets one, so a page can keep any point, the center included. Choosing a file uploaded for another page makes it a library file. See [Choosing files from the library](/basics/images-and-files#choosing-files-from-the-library).
- **Page Finder** compares the files of images and files fields by their alt text, description, file name, type, width, height, tags, language and the fields the media field adds, as **Gallery: Alt text**. A condition matches a page when one of its files does. See [Page Finder](/modules/finder).
- **Unused media** is a new [Insights](/modules/insights) source: files no live page, draft or page in the trash has used for 30 days, with their count and size. The `lynx_media` table gains an `unused_since` column, so run `php artisan migrate`.
- The page editor shows a library file's alt text and description as placeholders while the page has none of its own.
- The media library holds images, video and audio (ADR-0166). It takes video and audio (`mp4 webm mov m4v mp3 m4a wav ogg`), which uploads to the library refused before, and refuses documents: a PDF or spreadsheet in a files field belongs to its page, with no library row. The **Media library** screen loses its Documents filter, and a files field that takes only documents has no **Choose from library**. `library.extensions` in `config/lynx-media.php` sets the library's video and audio types.
- A field that holds library files can't be made private until they are removed from its pages. Before, its pages named files missing from the private disk, and the library counted the files as unused.
- The field screen lists those library files under **Keep the files private**, each linked to the pages holding it. Modules can add views under a field's settings with `AdminSlots::FIELD_SETTING`.
- A field address (`FieldAddress::url()`) with the `item` key of a file in an images or files field opens that file's details in the page editor. The library's page links use it.
- A video or an audio file plays in its details on the **Media library** screen, and stops when the dialog closes.
- **Videos** (ADR-0167). The new `videos` field type holds video files, each with a poster and captions per language in WebVTT files. The poster is an image from the media library, or a frame the editor picks in the page editor's player. `<x-lynx-video>` shows a video with its poster and a captions track for each language, the current language's on by default. The page editor marks a video without captions. See [Videos](/basics/images-and-files#videos).
- **Videos from other sites** (ADR-0168). `<x-lynx-embed :url="$page->trailer" />` shows a YouTube, Vimeo, Dailymotion or Loom video. With `as-image`, it shows a picture with a play button and plays the video in a dialog. The picture is the template's image or the video's own thumbnail, stored on the site, with `<x-lynx-image>`'s sizes. See [Videos from other sites](/basics/images-and-files#videos-from-other-sites).
- **Video previews.** In the page editor, a URL field holding the address of a video on YouTube, Vimeo, Dailymotion or Loom, or of a post on X, shows a player above the field.
- A file keeps the name it was uploaded with. The page editor shows it, and `$file->name()` returns it, such as `Price list 2027.pdf`, where it returned the stored name. `media.store` returns it as `name`. Files saved before keep showing their stored name. Library files are stored under names that end in 16 random characters, as page files are, so their addresses can't be guessed.
- A library file's details on the **Media library** screen show its alt text and description in language tabs, with a mark on an image's tab while its alt text is blank. The pages that use the file and **Delete file** move to a **Used in** tab, and its page links open in a new tab.
- A files field refuses a file whose content a browser runs, such as HTML, SVG or XML, whatever its extension. Before, only the extension was checked, so a web page named `report.pdf` was stored. The public disk served it as a PDF and private files were downloaded with `nosniff` and a sandbox, so it could not run.
- **Language tabs** in the admin name each language in the language the editor reads the admin in, such as "Inglês" for English to a Portuguese editor, unless the language has a `label` (ADR-0164). The line superusers see under a field's label shows its kind in the admin's language, with the type name on hover.

### Breaking changes

- `StoreMedia`'s constructor takes `UploadReader` and `LibraryUpload` in place of `RemoteFile`, so it has three arguments instead of two. The compatibility check counts this as two breaks: the number of arguments and the type of the second one. Code that runs the action with `lynx()->run()`, through MCP or from the container needs no change. Code that constructs it with `new` runs it with `lynx()->run(StoreMedia::class, ...)` or resolves it with `app(StoreMedia::class)` instead.

## 0.1.65

Released December 9, 2026. Adds `Selector::bind()` and `Selector::sanitize()`, which put a visitor's values in a selector as quoted values, so they can't add conditions of their own.

- **`Selector::bind($selector, $values)`** fills each `?` with the next value and each `:name` with the value under that key. An array becomes alternatives (`"a"|"b"`). A place without a value, or a value without a place, throws a `SelectorException`. See [Words in a selector](/basics/visitor-input#words-in-a-selector).
- **`Selector::sanitize($value)`** returns one value quoted for a selector you build piece by piece, such as `'search*='.Selector::sanitize($request->string('q'))`. A list returns quoted alternatives. See [Selectors built piece by piece](/basics/visitor-input#selectors-built-piece-by-piece).
- Inside a quoted selector value, a backslash before `\`, `"` or `'` now escapes it. Any other backslash stays as it is.
- The docs' search examples, the bilingual site guide and the Cookbook use the new helpers.
- ADR-0159.

## 0.1.64

Released December 9, 2026. A security update: the HTML sanitizer fix for CVE-2026-133756.

- Lynx requires symfony/html-sanitizer 8.1.12 or later. Earlier versions let a `<meta http-equiv="refresh">` URL through when a vertical tab or a Unicode space came before it. Lynx cleans the HTML of textarea fields with it on every save.
- Laravel Fortify 1.44 in the monorepo. Apps keep `^1.43`.

## 0.1.63

Released December 8, 2026. Adds Backups, a module that backs up the database every day and before risky changes, the Insights Agent, and a bar that shows unsaved changes on every edit screen. One `@api` constructor changed (see Other changes).

### Backups

- **New module, `lynxcms/backup`.** [Backups](/modules/backups) backs up the database every day, on spatie/laravel-backup, and copies each zip to the disks you choose. It supports SQLite (a copy made with `VACUUM INTO`, or an SQL dump) and PostgreSQL (`pg_dump`).
- **Settings > Backups** lists the backups and makes one on request. People with `backup.manage` download a backup after confirming their password.
- **`php artisan lynx:backup:restore {id}`** restores a backup. It asks for the database's name, puts the site in maintenance mode and makes a safety backup first. `--files` also puts files back.
- **`lynx:migrate` offers a backup first** when a backup module is installed. `--force --backup` backs up without asking, for deploy scripts.
- **Insights backs up the database before an approval**, following `LYNX_INSIGHTS_BACKUP` (`ask`, `always` or `never`). A backup from the last 10 minutes serves instead of a new one. See [Backing up before an approval](/modules/insights#backing-up-before-an-approval).
- `lynx:doctor` warns when no backup finished in the last 26 hours, the latest one failed, the dump program is missing or backups go to one disk only. See [Checks](/modules/backups#checks).
- `LynxCms\Contracts\Backups\DatabaseBackups` lets another module make the backups, with the `BackupStarted`, `BackupCompleted`, `BackupFailed` and `BackupRestored` events.
- ADR-0158.

### Admin

- **Unsaved changes bar.** While a form has changes nobody saved, a bar at the bottom of the screen says so, with Discard and the screen's save button. Leaving the screen with changes asks first. It shows on the page editor, the schema and settings screens, and the module screens. `LYNX_ADMIN_UNSAVED_BAR=false` hides it, and leaving still asks first.
- **Every save shows a notice.** Saves that open another screen, such as a new template or a deleted role, show it on that screen. Saving a menu item, turning page passwords on or off and deleting an old URL now show one too. The page cache and sitemap screens use the notice instead of a line of gray text.
- The sidebar's counts follow changes made on a screen, such as an insight dismissed or a submission read. A screen updates its badge with the `lynx-nav-badge` browser event (see `Navigation::add()`).

### Other changes

- **The Insights Agent**, in `lynxcms/ai`, is an insight source that reads the site with an AI model and suggests up to five changes per report. It is off by default: `LYNX_INSIGHTS_AGENT=true` turns it on. See [The Insights Agent](/modules/insights#the-insights-agent).
- `LynxCms\Insights\Actions\ApproveInsight` takes a fourth constructor argument, `ApprovalBackups`. Actions are made by the container and run with `lynx()->run()`, so apps that run it need no change. Only code that constructs it with `new` does.
- `insights.approve` takes `backup` (true or false).
- laravel/passkeys 0.3.

## 0.1.62

Released November 27, 2026. Adds Insights, a module that suggests changes every month for editors to approve, and a contract for page metrics. No breaking changes. Sites that install Insights run `lynx:migrate`; others have no database changes. See the [upgrade guide](/prologue/upgrade#from-0-1-61-to-0-1-62).

### Insights

- **New module, `lynxcms/insights`.** [Insights](/modules/insights) writes a report of suggested changes on a schedule (`LYNX_INSIGHTS_SCHEDULE`) or on request (`lynx:insights`). Each insight shows its reason, the numbers it rests on and its pages, and often a plan of actions. Editors review it, then approve, archive or dismiss it on the Insights screen, and the sidebar and home screen show how many are open.
- **Five sources:** missing translations (with a plan that translates the most linked pages into their drafts, when a translation provider is set), stale drafts, broken links, missing descriptions (from the SEO module), and neglected popular pages (with page metrics).
- **Approving runs on the queue**, a job per step, with a progress bar and the state of each page. Steps that fail for a reason outside Lynx are tried three times; a failed step keeps its error, shown in a dialog, and approving again runs only the steps that did not finish. **Stop** ends a running approval. `lynx:doctor` warns about an insight that stopped making progress.
- **Insights reads in each editor's language:** titles, reasons and evidence are stored as translation keys, and Review changes describes each step from the plan.
- Sites add their own sources with `InsightSourceRegistry::add()`. See [Writing your own source](/modules/insights#writing-your-own-source).
- ADR-0155, ADR-0156 and ADR-0157.

### Other changes

- **`LynxCms\Contracts\Metrics\PageMetrics`** lets a site give Lynx its page view counts. Lynx stores no visitor data and binds nothing by default. See [Page metrics](/modules/insights#page-metrics).
- The admin has BlatUI's presence dot (`x-lynx-admin::ui.presence`), with theme colors.
- Each module with an admin screen shows a screenshot in its README.

## 0.1.61

Released November 26, 2026. Fixes found while building a site from a draft and deploying it from a content package: duplicating pages with a required text field, installing after an import, and editing the texts in matrix block views. No database changes and no breaking changes. See the [upgrade guide](/prologue/upgrade#from-0-1-60-to-0-1-61).

### Changes

- Strings in matrix block views (`templates/fields/{field}/{type}.blade.php`) are now the strings of every template that offers those blocks, so editors can change them in the admin. Before, only the template's view and the views it includes were read.
- `lynx:install` after `lynx:import --with-schema`, the documented way to start a new environment, no longer fails with "Another page under the same parent already uses the name [not-found]". It now chooses the not-found page the package brought.
- Duplicating a page whose template requires a text field, such as a required summary, no longer fails with "Summary is required in the default language". Fields that only name pages, page fields and rich text, now go in the copy's first save.
- A page cache flush also deletes `lynx-cache.trash-*` folders an earlier flush left in `public/`, and a static export leaves them out. An app with a published `config/lynx-static.php` adds `'lynx-cache.trash-*'` to its `exclude` list.
- The static site docs say that files in `paths` are written as the site sends them, and how a listing keeps sorting and paging on a static host.

## 0.1.60

Released November 26, 2026. Security fixes from reviews of the core, media, admin and forms packages, image sizes in a queue, and images scaled down in the browser before they upload. No database changes. See the [upgrade guide](/prologue/upgrade#from-0-1-59-to-0-1-60).

### Breaking changes

- The constructors of `UpdateTemplate`, `UpdateField` and `DuplicatePage` take one more argument. Laravel's container builds them as before; code that builds one with `new` resolves it with `app()` instead.
- `AdminAssets::NAME` and `FormSchema::NAME_PATTERN` end with the `D` modifier, so a name with a trailing line break no longer matches.
- `FormComponent::_startUpload()` declares a `void` return type. A component that extends `FormComponent` and overrides it declares `void` too.
- `pages.save` refuses a newly added page reference (a page field, a page subfield or a rich text link) to a page the actor may not view, or one that does not exist. Pages a field already holds are kept.
- A date question in a form takes only `Y-m-d`, as a date input sends it.
- `forms.view` reads submissions and marks them read or new. Marking them archived or spam, and writing notes, need `forms.manage`.

### Changes

- Image sizes in a queue: with `LYNX_MEDIA_QUEUE_SIZES=true` and a queue worker, sizes a page shows for the first time are made by queued jobs, and the page shows the nearest image that exists meanwhile. The page cache stores the page once the sizes are made. Off by default. See [Sizes in a queue](/basics/images-and-files#sizes-in-a-queue).
- `LynxCms\Contracts\Pages\PageCache::SKIP` names the request attribute that keeps a page out of the page cache, for code that doesn't depend on `lynxcms/cache`.
- Images larger than an images field's maximum are scaled down in the browser before they upload, so photos from phones fit the upload limit and upload faster. See [Uploading in the admin](/basics/images-and-files#uploading-in-the-admin).
- Selectors from outside the site's code run under a policy (ADR-0153): `SelectorPolicy::forVisitors($fields)` for a selector a visitor sends, passed as `policy:` to `lynx()->pages->find()`, and `forActor()` for agents, the Finder, the admin's search box and its page pickers, which use only fields the actor may view. See [Selectors](/basics/selectors).
- Only superusers change a field's access or lock, or lock a field on a template.
- Redirects and hreflang links are built from `APP_URL`.
- Media: values accept only files the page itself stores; visitors get only private files the live page shows; uploads are refused for fields the actor may not edit; image types are checked from the file's header; more extensions browsers run are refused.
- Admin: the New page screen opens only for users who may create under the parent; trash and delete warnings name only pages the user may view; account security actions ask for the password again once its confirmation expired; admin and sign-in screens refuse framing by other sites.
- Forms: uploads start only for a form's own file questions, a file's content must fit its name, references to submissions work on PostgreSQL, and the inbox search treats `%` and `_` as written.
- The training guide's course manager may view `/locations/`, as a session names one.

## 0.1.59

Released November 24, 2026. Field access per role: a field can name the roles that see it and the roles that edit it, in the admin, through agents, and in the Finder. The field screen gets more tabs, and its Preview tab shows the page editor's own inputs. No database changes. See the [upgrade guide](/prologue/upgrade#from-0-1-58-to-0-1-59).

- Field access per role: a field can manage which roles see it and which edit it (**Access** on the field's page, or `access` in its settings), with a View and an Edit box per role; with none ticked, only superusers may. Other roles don't see the field in the page editor, through agents or in the Finder, or see it read only, and `pages.save` refuses their changes to it. Superusers and the site's code always may, and visitors are not affected. See [Field access per role](/admin/permissions#field-access-per-role).
- The field screen has more tabs: **Basics** (what the field holds, its name, languages, and help), **Settings** (its kind's own settings), **Access**, **Advanced** (loading, locking, and deleting), and **Preview**. A repeater or matrix keeps its builder and **Limits and display** tabs. A tab with an error shows a dot.
- The field screen's **Preview** tab shows the page editor's own input for text, email, URL, icon, textarea, number, date, and time fields, with the settings the form holds: a rich text field shows the rich text editor with its tools, and a length limit shows the character counter. What is typed there is not saved.

## 0.1.58

Released November 24, 2026. Locked fields that only the site's code writes, kept when drafts are published and revisions restored; the editor's display and locking as separate settings, with fields that open and close and fields that load when opened; and images and files with a file per language. No database changes. See the [upgrade guide](/prologue/upgrade#from-0-1-57-to-0-1-58).

### Breaking changes

- `TemplateField::editor()` returns `FieldDisplay::Open` for a field stored as `editor: locked`, and `isLocked()` says it is locked. `editor()` and `FieldDisplay::Locked` are deprecated: use `display()`, `isLocked()` and `isEditable()`.
- `pages.save` refuses values for locked fields unless the code runs as the command line or the system: people in the admin, MCP clients and the agent are refused, where before only the page editor's input was hidden. Code in a web request that writes them wraps the save in `lynx()->actingAs(Actor::system(), ...)`.
- The constructor of `PublishDraft` takes a `TemplateRegistry`. Laravel's container builds it as before; code that builds one with `new` resolves it with `app()` instead.

### Changes

- Locked fields: lock a field on every template (its **Advanced** settings, or `locked` in its settings) or on one template (`locked` on the template's field). Editors, MCP clients and the agent see the value and can't change it; only the site's code writes it. Publishing a draft and restoring a revision keep a locked field's live value, and `describe_schema` marks it. See [Locked fields](/basics/templates-and-fields#locked-fields).
- A template's field can be `open_collapsible`: open, with a header that closes it. Locked combines with every display, so a field can be closed and locked.
- `lazy` on a template's field draws a field that starts closed only once an editor opens it, for pages with big repeaters, matrices or page lists.
- Images and files fields can have a file per language (`per_language`, **A file per language** in the field's settings): the editor shows a tab per language, with the language's own files and the shared ones in two groups, templates read the current language's files with fallback, and a single-image field returns the visitor's language's image. `media.store` takes a `language`. See [A file per language](/basics/images-and-files#a-file-per-language).

## 0.1.57

Released November 24, 2026. Drafts that add and rename languages, forms copied between sites as JSON, an inbox with pages, a date filter, select all and bulk delete, a person's data found by email address, retention per form, Duplicate, a daily summary for busy forms, optional Cloudflare Turnstile, toggles shown as a switch, and the admin's sections as one component. No database changes. Sites with forms get two new form settings when `forms.install` next runs. See the [upgrade guide](/prologue/upgrade#from-0-1-56-to-0-1-57).

### Breaking changes

- The constructor of `BuildDraft` takes a `DraftRunner` in place of a `DraftCompiler` and a `DraftBuilder`. Laravel's container builds it as before; code that builds one with `new` resolves it with `app()` instead.

### Changes

- Drafts: `children: false` makes a template whose pages may have no children, and `lynx:draft --from-site` writes it that way instead of under `settings`. `checkbox` is read as `toggle`, in the short and the long form. The drafting docs list the settings a field can have on a template (`show_if`, `width`, `description` and more) and every template key. See [Drafting the schema](/basics/templates-and-fields#drafting-the-schema).
- A toggle field's new `input` setting shows it as one checkbox (`checkbox`, the default and what editors saw before) or as a switch (`switch`). In a draft, `toggle:switch`. See [the toggle field](/basics/field-types#toggle).
- `lynx:draft --stub` writes a blog that uses every draft option, with a comment on each, in place of the events example. [A draft in two languages](/basics/templates-and-fields#a-draft-in-two-languages) shows the same blog with labels and options in English and Portuguese.
- Drafts take a `languages` section, which adds and changes languages before the fields and templates whose labels use them, in the same transaction. The entry marked `default: true` is the site's default language, so `en: { name: English, default: true }` renames a new site's `default` to `en`. A draft never removes a language or makes another one the default. `--from-site` writes the languages of a site with several, and the `schema.draft` tool takes them too. See [A draft in two languages](/basics/templates-and-fields#a-draft-in-two-languages).
- Fixed: dates in a draft's page values, such as `starts_on: 2026-12-01`, saved today's date. YAML read them as timestamps, which the date field turned into today. Drafts now read them as dates, and a date field refuses a value it can't read as a date instead of saving today.
- Forms built in the admin can be copied to another site as JSON: **Export** and **Import form** in **Forms › Forms**, `lynx:forms:export` and `lynx:forms:import`, and the `forms.import` action. The file holds the title, messages and fields, and leaves out recipients and submissions. The imported form is unpublished. See [Copying a form to another site](/modules/forms#copying-a-form-to-another-site).
- The forms inbox has numbered pages of 25, 50 or 100, a filter for when submissions arrived, a box that ticks the whole page, **Select all** for every match on every page, and **Delete** after a count of what goes. Two actions do the work a chunk at a time: `forms.update_submissions` and `forms.delete_submissions`, for a list or a filter. The CSV export takes the inbox's filters. The notice after marking submissions was in English in every language; it is translated now.
- **Forms › Personal data** lists every submission where an email address is a whole answer, across forms and statuses, then exports them as JSON or deletes them after a count, for a person's data request. `PersonalData` and the `email` key of a submission filter do the same in code.
- A form can keep its submissions for a set time: the builder's **Delete submissions after (days)**, `retentionDays()` on a form in code, or `LYNX_FORMS_RETENTION_DAYS` for every form. The daily purge then deletes older submissions in any status, with their files. Existing sites get the builder setting when `forms.install` next runs (see the [upgrade guide](/prologue/upgrade#from-0-1-56-to-0-1-57)).
- **Duplicate**, next to each form in Forms › Forms, copies a form within the site with its settings, unpublished (`forms.duplicate`).
- A busy form can mail one summary a day instead of each submission: the builder's **Mail a daily summary instead of each submission**, or `digest()` in code. `lynx:forms:digest` runs daily at `LYNX_FORMS_DIGEST_AT` (08:00) through `forms.send_digest`, and lists what arrived since the last summary, spam left out.
- Cloudflare Turnstile can guard public forms: set `LYNX_FORMS_TURNSTILE_SITE_KEY` and `LYNX_FORMS_TURNSTILE_SECRET`, or let a superuser save the keys in **Forms › Forms › Spam protection** (the secret stored encrypted). Off without keys. See [Spam](/modules/forms#spam).
- A form's name says what it may hold (lowercase letters, digits and dashes, such as `contact-us`) under the name box and when it is refused, and the admin takes `Contact` as `contact`.
- The admin's collapsible sections look and work as the page editor's: `<x-lynx-admin::section>` is a card whose heading opens and closes it, remembered in the browser and opened when it holds an error. **Import form**, **Advanced** on the field form and **Advanced** on page cache rules use it.
- The field form's Preview tab draws the control the page editor uses: one checkbox for a toggle, where it showed a switch, and for choice and page fields the select, radios, checkboxes or search their `input` setting names, with their first options.

## 0.1.56

Released November 24, 2026. An index of page references with a References tab, reports and rich text links that follow their page, events muted during imports, a warning before trashing a referenced page, labels and messages in the editor's language, `lynx:install` without the admin and with a module picker, page status shortcuts and `create()`, and `update()` refusing keys it doesn't know. One new table, `lynx_page_references`: run `php artisan lynx:migrate`. See the [upgrade guide](/prologue/upgrade#from-0-1-55-to-0-1-56).

### Breaking changes

- Permission labels moved from `lynx-admin::roles.permissions` to `lynx::permissions`. An app that overrides them moves its lines. Labels of `search.manage` and `finder.share` are translated too.
- Sort keys, the search index, media folders, and page password caches now update from upkeep listeners that every action event reaches after commit, even when muted. `Event::fake()` in an app's tests no longer stops them. Tests that faked events to leave the search index stale need another way.
- `TextareaType` implements `ReferencesPages`: `pageIds()` returns the pages its rich text links name, and none for plain text and Markdown. Code that reads every `ReferencesPages` value as a list of page ids should check for `TextareaType` first.
- `lynx()->templates->update()`, `fields->update()` and `languages->update()`, and their actions over MCP, refuse input keys they don't know. A key such as `'hasUrl'` used to change nothing without a word; the error now names the snake_case key, `has_url`. Code that passed extra keys to these actions gets a validation error and drops them. See [Naming](/getting-started/concepts#naming).
- The translation key `lynx-admin::home.date_format` is gone. An app that translates the admin into another language can delete it.
- The constructors of `UpdateTemplate`, `MakeFieldTranslatable`, `SwitchTemplate`, `TrashPage`, `DeletePage`, `SavePage` and `PagesApi` take new services. Laravel's container builds them as before; code that builds one with `new` resolves it with `app()` instead.
- `backlinks()` on `lynx()->pages` gained the optional `$pages` and `$branch` parameters. A class that overrides it adds them.
- `PermissionRegistry::CORE` lists the new `page_references.manage` permission.

### Changes

- **Dates and numbers follow the language.** Dates in the admin, the finder, forms, and the static export take the order of the language the editor reads, where several always used the English order. Numbers and file sizes do too, in the forms visitors see as well. The home screen shows today's date without the weekday, and its lists show the year.
- `lynx:make:view` prints date fields with `isoFormat('LL')` (or `LLL` with a time), where it wrote `D MMMM YYYY`, which put the parts in the wrong order in many languages. Views already written keep the old pattern: replace it in them. See [Field Types](/basics/field-types#date).
- `lynxcms/core` now requires PHP's `intl` extension, which Laravel's `Number` class needs.
- **Labels follow the editor's language.** Field and template labels, descriptions, notes, tabs, sections, and choice options in the admin show in the language the editor reads the admin in, when the site has them in it. For a language the site does not publish in, `lang/{locale}/lynx-schema.php` translates them, and modules translate what they install with `SchemaWording`. Pages, forms, and what visitors read stay in the content language ([ADR-0140](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0140-labels-follow-the-language-the-editor-reads-the-admin-in)). See [Labels in another language](/admin/#labels-in-another-language).
- Messages about a refused save of a page (a missing field, a name already in use, a locked page) read in the editor's language, in English, Portuguese, and Spanish. So do selector errors, which Page Finder and the admin's search show. So does the rest of core: fields, templates, roles, drafts, schedules, the trash, and refusals for lack of a permission. So do the modules and the admin ([ADR-0141](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0141-messages-people-read-come-from-language-files) to [ADR-0144](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0144-modules-translate-their-messages-and-the-labels-they-install)). Code that compares the text of these errors should compare their keys.
- The fields and templates that Lynx and its modules install (menus, forms, SEO, sitemap, page cache, and page passwords) show Portuguese and Spanish labels and help to editors who read the admin in those languages. Nothing changes in the database, and labels a site reworded stay as they are ([ADR-0144](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0144-modules-translate-their-messages-and-the-labels-they-install)).
- **Warning before trashing a referenced page.** The trash and delete confirmations in the page tree, the Children tab, and Page Finder list the pages elsewhere that reference the branch in a page field, with links to open them. The `pages.trash` and `pages.delete` actions list their ids under `referenced_by` in their change, so a dry run and the activity log show them too. See [The trash](/basics/publishing#the-trash).
- `lynx()->pages->backlinks()` takes a list of pages as well as one, and `branch: true` counts the pages below each one and leaves out references from inside those branches and from the trash. See [the page field](/basics/field-types#page).
- **An index of page references.** A new table, `lynx_page_references`, holds one row per reference a page field holds, with the field and the repeater or matrix item it sits in. Saves, template switches, and changes to a template's fields keep it current, and its migration fills it on existing sites (run `php artisan lynx:migrate`). `backlinks()` and the trash warning read it in one query instead of searching every page field. They now leave out values of fields the page's template no longer uses, and drafts until they are published ([ADR-0145](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0145-an-index-of-page-references-with-events-field-addresses-and-reports)). See [the page field](/basics/field-types#page).
- A save that adds or removes references lists them under `references` in its change, with `added` and `removed`, and dispatches `PageReferencesChanged` after it commits. See [Events](/deeper/actions-and-hooks#events).
- The `page_references.rebuild` action and `php artisan lynx:page-references:rebuild` compare the index with the stored values and fix the rows that differ. A dry run counts them. Agents need the new `page_references.manage` permission to run it.
- **Muting events.** `lynx()->withoutEvents($callback)` mutes action events while the callback runs, every event or only the listed classes. Muted content changes reach listeners as one `ContentBatchChanged` when it ends, so caches and menus stay correct. `content.import` takes `events: false` and `lynx:import` takes `--without-events` ([ADR-0145](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0145-an-index-of-page-references-with-events-field-addresses-and-reports)). See [Muting events](/deeper/actions-and-hooks#muting-events).
- **References tab.** The page editor has a References tab listing the pages that reference the page, 50 at a time and only those the editor may view. Each one links to the field and the repeater or matrix item that holds the reference. It replaces the Settings tab's "Linked from" panel ([ADR-0145](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0145-an-index-of-page-references-with-events-field-addresses-and-reports)).
- **Field addresses.** `/lynx/pages/{id}/edit?field=&item=&lang=` opens the editor at one field, in that language, scrolled to the field or item. `LynxCms\Admin\Editor\FieldAddress::url()` builds it, for "Edit this" links on a site. See [The admin](/admin/).
- **Page references screen.** The admin has a **Page references** screen under Settings, with reports on broken links (to deleted, trashed, or unpublished pages), pages nothing links to, and the most linked pages, limited to pages the user may view. Users with `page_references.manage` can check the index and rebuild it on the queue. See [Page references](/admin/#page-references).
- **Rich text links follow their page.** A link to a page chosen in the link dialog stores the page's id (`data-page`). Pages show it with the page's current address in the language shown, and visitors see only its text when they could not open the page. The page references index, the References tab, `backlinks()`, and content packages include these links. The HTML cleaner keeps `data-page` on links, whole numbers only. See [the textarea field](/basics/field-types#textarea).
- New reference page: [Public API](/reference/public-api) lists every `@api` class, interface, trait and enum by package, with what it is. `composer docs:api` writes it from the code, and a test fails when it falls behind.
- **Shortcuts.** `lynx()->pages->publish()`, `unpublish()`, `hide()`, `unhide()`, `lock()` and `unlock()` change one status flag each, through `setStatus()`. `lynx()->fields`, `templates` and `languages` take `create()` as well as `add()`. See [Publishing](/basics/publishing#page-status).
- `lynx:install` asks which free modules a site lacks to add, with the admin ticked, and adds them with Composer before it installs. `--modules=admin,menus,seo` names them for deploy scripts. See [Installation](/getting-started/installation#running-the-installer).
- Fixed: with only `lynxcms/core` installed, `lynx:install` warned that no one could open the admin and suggested the admin's command, and `lynx:migrate` left a new site without its default language. `lynx:install` now speaks of the admin only when `lynxcms/admin` is installed, and `lynx:migrate` runs it when Lynx is not installed yet.
- Fixed: messages of Laravel's rules called every field "value" ("The value field must be an integer."). They name the field by its label now.
- Fixed: on a site whose `APP_FALLBACK_LOCALE` is a language Lynx has no text in, such as French or Estonian, the admin showed translation keys (`lynx-admin::home.title`). Lynx's wording now reads English there. The app's own translations keep Laravel's rules.
- Fixed, in the training site starter: its booking route loaded the session with `lynx()->pages->get()`, which returns unpublished pages, so a visitor who guessed an id could book an unpublished session. It now uses a selector, which leaves out sessions visitors can't open. Apps built from the starter make the same change in `BookingController::store()`. See [`$page` and `lynx()->pages`](/getting-started/concepts#page-and-lynx-pages).

## 0.1.55

Released November 21, 2026. Static exports that work on any host, and no more links to Vite's dev server in them. No database changes.

- **One static export for any host.** Links, scripts, styles and images in an export start from the site's root (`/about`), so the same folder works on the live host, a preview and a local server (`php -S 127.0.0.1:8000 -t dist`). Canonical tags, alternates, meta tags, structured data and the sitemap keep the full address. The pages at old addresses send visitors on from the root too. Set `lynx-static.relative_links` to `false` for the earlier full addresses.
- **Exports load the built assets while Vite's dev server runs.** An export made with `npm run dev` running pointed pages at the dev server on your machine, so the live site loaded no styles or scripts and the browser reported CORS errors. The export now ignores Vite's `hot` file and leaves `fonts-manifest.dev.json` out.

## 0.1.54

Released November 20, 2026. Books in the SEO module's structured data, the menu editor's item form below the tree, and a guide to SQLite's write ahead logging. No database changes.

- **Books in structured data.** The SEO module maps templates to schema.org's `Book`, with `isbn`, `numberOfPages`, `bookFormat` (`paperback`, `hardcover`, `ebook`, `audiobook`), `inLanguage` and `offers`, and tells social networks the page is a book (`og:type` `book`). `JsonLd::openGraphType()` gives a page's `og:type`.
- **The menu editor's item form below the tree.** Beside the tree, the panel was too narrow for the form's three kinds of item (section label, page, custom link), which overflowed it. The form now opens below the tree, up to 42rem wide, and scrolls into view when it opens.
- **SQLite's write ahead logging, documented.** [Database](/getting-started/database#write-ahead-logging) explains what WAL mode changes, how to turn it on in `config/database.php` (`journal_mode`, `busy_timeout`, `synchronous`), when it helps, and what it costs: local disks only, two more files, and backups with `.backup` or `VACUUM INTO` rather than copying the file.

## 0.1.53

Released November 20, 2026. Accessibility of the admin (errors tied to their fields, notices that wait, landmarks, contrast in dark mode), emails when two-factor authentication changes, browser tests of the sign-in flows, a smaller public API before 1.0, and a PHPStan rule that keeps database writes in actions. No database changes.

### Breaking changes

- The admin's `SchemaOwners::register()` is gone, after being deprecated since [ADR-0115](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0115-core-knows-which-schema-belongs-to-lynx-and-its-modules). Modules register their templates and fields on `LynxCms\Core\Schema\SchemaOwners` from their service provider.
- **A smaller public API before 1.0.** 127 classes go from `@api` to `@internal`: service providers, the admin's Livewire screens, Blade component classes, table and schema helpers, and the inner parts of Page Finder, schema drafts and search. Every action is now `@api`, and every class carries one of the two markers, which a test checks. See [documentation/reports/api-audit-2026-11.md](https://github.com/LynxCMS/lynxcms/blob/main/documentation/reports/api-audit-2026-11.md) ([ADR-0131](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0131-the-public-api-before-10)).
- `lynx()->pages->find()` and `childCounts()` no longer take a `$scope` argument. It served the admin's own lists, which now use Lynx's internal page finder.

### Changes

- **Two-factor authentication notices.** Lynx emails a user when two-factor authentication is turned on or off for their account, by them, a superuser's reset or `lynx:two-factor:reset`. While it is required, **Access > Users** marks admin users who haven't set it up yet. See [Who has it, and emails when it changes](/admin/sign-in#who-has-it-and-emails-when-it-changes) ([ADR-0135](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0135-notices-when-two-factor-authentication-changes)).
- **No second password prompt after signing in.** The password typed to sign in counts as confirmed, so **Account security**, where two-factor authentication is set up, opens without asking for it again. Before, a first sign-in with two-factor authentication required asked for the password twice in a row. Browser tests of the sign-in flows found it ([ADR-0137](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0137-browser-tests-of-the-sign-in-flows)).
- **Invitation links that no longer work say so at once.** A used, replaced or expired link shows that the invitation can't be used, with a link back to sign in, instead of a password form that failed only when sent.
- **Changing the password on Account security goes through Fortify.** It runs Fortify's `UpdatesUserPasswords`: Lynx's own when Lynx signs users in, your app's when your app configures Fortify, so your app's password rules and anything else its `UpdateUserPassword` does apply in the admin too. Before, the screen saved the password itself.
- **Error messages tied to their fields.** In the admin and in the Forms module's public forms, a field with an error points to the message (`aria-describedby`), so a screen reader on the field reads why it is invalid. Admin modules give their messages `data-error-for` ([ADR-0138](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0138-error-messages-tied-to-their-fields-in-the-browser)). Notices wait while the pointer or the focus is on them, the whole sidebar is one navigation landmark, and the page editor's second breadcrumb is named "Parent pages".
- **Accessibility fixes in the admin,** from a review against WCAG 2.1 AA ([documentation/reports/accessibility-review-2026-11.md](https://github.com/LynxCMS/lynxcms/blob/main/documentation/reports/accessibility-review-2026-11.md)): a skip link to the screen's content, the sidebar's links as a proper list, language tabs tied to their panels, hidden pages in the tree readable and marked with an icon, the tree's row hover, buttons and selected title, and the sidebar's hover, tinted with the accent, readable links in dark mode, and notices and search results announced to screen readers. A site that sets an accent for light mode only gets it lightened in dark mode until it reads on the dark background ([ADR-0136](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0136-the-admin-meets-wcag-21-aa-checked-with-axe)).
- A new page, [Versioning and Support](/prologue/versioning), says what each version number promises from 1.0 on, how deprecations work and how long each version gets fixes.
- `lynx()->pages->inTrash($page)` tells whether a page is in the trash, directly or below a trashed page. Apps used Lynx's internal `Trash` class for this.
- [Extending the admin](/admin/extending) documents four hooks for modules: `TemplateChoices`, `BacklinkFilter`, `TreeMarkers` and `LinkFiles`.
- **Lynx's own code:** a PHPStan rule now fails the build on a database write outside an action ([ADR-0139](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0139-phpstan-keeps-database-writes-in-actions)), and the Forms module is analysed by PHPStan too.

## 0.1.52

Released November 19, 2026. No changes to the packages: the training site starter now expects its owner to set up two-factor authentication before the admin opens, so it can follow 0.1.51. Nothing to do when upgrading.

### Guides

- [Members Area](/guides/training-site/members) says that staff set up two-factor authentication on **Account security** before any other admin screen, and members are not asked.

## 0.1.51

Released November 19, 2026. Sign-in security: two-factor authentication required for the admin, temporary passwords for sites that send no email, every other session signed out when a password changes, and no more open mode. One new table: run `lynx:migrate`. See the [upgrade guide](/prologue/upgrade#from-0-1-50-to-0-1-51).

### Breaking changes

- **No more open mode.** `LYNX_OPEN_UNTIL_ROLES` is gone: a user without a role never has any right, whatever the configuration. A new site gets its first superuser from `lynx:install` or `lynx:superuser` ([ADR-0127](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0127-no-open-mode-and-no-role-for-people-who-sign-up)).
- **People who sign up get no role.** Install no longer creates the `guest` role, and `LYNX_REGISTRATION_ROLE` is gone: Lynx gives sign-ups no role. Without a role, a sign-up sees the website and never the admin, as a guest did. Sites that already have the role keep it and its assignments. An app that set `LYNX_REGISTRATION_ROLE` assigns the role in its own registration code instead; see [People who sign up](/admin/permissions#people-who-sign-up).
- **Two-factor authentication is required for the admin.** Everyone who opens the admin sets it up on **Account security** before any other screen; members who never open the admin are not asked. Superusers reset it for a user who lost their phone with **Reset two-factor** on the Users screen, or `php artisan lynx:two-factor:reset` on the server. Set `LYNX_ADMIN_REQUIRE_TWO_FACTOR=false` to turn it off, for example locally. See [Requiring two-factor authentication](/admin/sign-in#requiring-two-factor-authentication) ([ADR-0128](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0128-two-factor-authentication-required-for-the-admin)).
- **Adding a user needs at least one role,** by invitation or temporary password.

### Security

- **A password change signs out every other session.** A reset, a temporary password, a new password after a temporary one, or a change on **Account security** ends the user's other sessions and "Remember me" cookies, through Laravel's `auth.session` on every admin route. Admin components also run the two-factor and temporary password checks on every update, as screens do. See [Sessions and sign-in attempts](/admin/sign-in#sessions-and-sign-in-attempts) ([ADR-0129](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0129-a-password-change-ends-the-users-other-sessions)).
- **Sign-in is limited per account too:** 30 attempts an hour for one email from any address, beside 5 a minute from one address.
- Files sent with forms download with `X-Content-Type-Options: nosniff`.
- The findings and fixes of this release's security review are in [documentation/reports/security-review-2026-11.md](https://github.com/LynxCMS/lynxcms/blob/main/documentation/reports/security-review-2026-11.md).

### Admin

- **Temporary passwords.** A superuser can add a user with a temporary password instead of an invitation, or give one to someone who forgot theirs. It is shown once, expires after 1 day, and the user is required to change it on first sign-in. An expired one signs the user out on their next admin request. `LYNX_ADMIN_AUTH_MAIL=false` turns off invitations and reset links for sites that send no email. See [Temporary passwords](/admin/sign-in#temporary-passwords) ([ADR-0126](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0126-temporary-passwords-and-an-admin-that-sends-no-email)).
- **Password rules on every password form.** The reset, invitation, new password and **Account security** forms list the app's `Password::defaults()` and tick each rule as the user types. See [Password rules](/admin/sign-in#password-rules).
- The Users screen's **Invite user** form is now **Add user**.

### Core

- Two actions can no longer share a name: the action registry refuses the second one.

## 0.1.50

Released November 18, 2026. The admin in Spanish, and a View button in the forms inbox. No database changes. See the [upgrade guide](/prologue/upgrade#from-0-1-49-to-0-1-50).

### Admin

- **The admin in Spanish.** Every package ships Spanish (Spain) wording, and editors can pick Español under Language in their menu. Sites that list their own `lynx-admin.locales` in a published config add `'es' => 'Español'` there. See [the admin's language](/admin/#the-admin-s-language).
- The forms inbox has a View button on each row, next to the status, that opens the submission.

## 0.1.49

Released November 18, 2026. Building blocks for gated downloads: temporary links to files, and form components that narrow a choice and answer with their submission. Groups for an item's fields, and a clearer condition in the form builder. No database changes. See the [upgrade guide](/prologue/upgrade#from-0-1-48-to-0-1-49).

### Files and forms

- **Temporary links to files.** `$file->temporaryUrl(now()->addDay())` gives a signed link that downloads a page's file until it expires, without asking the page's rules: for a gated download, say. It works for private and public files. See [Temporary links](/basics/images-and-files#temporary-links) ([ADR-0125](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0125-temporary-links-to-files-and-form-components-that-answer-with-them)).
- **Form components can narrow a choice and act on their submission.** A subclass of `FormComponent` overrides `fieldOptions()` to offer fewer options on a page (they are shown and checked), and `afterSent()` to answer with something made from the stored submission, such as a temporary link. See [Adding behavior](/modules/forms#adding-behavior) ([ADR-0125](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0125-temporary-links-to-files-and-form-components-that-answer-with-them)).
- **The form builder's condition is clearer.** Its two fields sit in a Condition box with help, examples and a link to the forms docs, labelled "Show only when the field" and "has the answer". Existing sites get the new wording the next time `forms.install` runs (see the [upgrade guide](/prologue/upgrade#from-0-1-48-to-0-1-49)).

### Admin

- **Groups of an item's fields.** A repeater's or block type's field may start a `group`: a box in the admin with a heading, help above, and notes and a link below, around it and the fields after it up to the next group. See [repeater](/basics/field-types#repeater).
- The Search index screen's "Test Indexed Words" title is now "Test indexed words", in sentence case like the rest of the admin.

### Docs

- New pages: [Choosing a Database](/getting-started/database) and a [Selector Cheat Sheet](/reference/selectors). The docs recommend SQLite for most sites ([ADR-0124](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0124-sqlite-is-the-recommended-database-for-most-sites)).

## 0.1.48

Released November 17, 2026. Search finds singular and plural forms, the admin gets a path you choose, branding for dark mode, hints and a home screen you arrange in code, and `!=` on translatable fields now works as on shared fields. Run `php artisan lynx:search-index` once after updating; no database changes. See the [upgrade guide](/prologue/upgrade#from-0-1-47-to-0-1-48).

### Search

- **Search finds singular and plural forms** in Portuguese, English, French, Spanish, Italian, German and Dutch: `livros` finds "livro", `animal` finds "animais", `estacoes` finds "estação", `cities` finds "city", `canciones` finds "canción", and `Häuser` finds "Haus". Regional variants (`pt-BR`, `en-US`, `en-GB`, `fr-CA`) use their language's rules. Only plurals are matched, so results stay predictable. A site adds rules for another language, or replaces Lynx's, with `WordReducers::register()`, and can extend Lynx's reducers for a regional locale (a Canadian French one extending `FrenchPlurals`, say); `lynx.search.reduce_plurals` turns it off. Run `php artisan lynx:search-index` once after updating. See [Search in your languages](/basics/languages#search-in-your-languages) ([ADR-0119](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0119-search-finds-singular-and-plural-forms-through-a-plural-reducer-per-language)).
- **Settings › Search index** in the admin has an Overview tab and a Tools tab. The overview shows how many pages each language has in the index and how many have their own text there (the rest are indexed with their fallback text), which fields each template indexes, with the site's templates apart from those of Lynx and its modules. The tools rebuild every page, a site template or a system template, and Test Indexed Words shows the words a page is found by. The `search_inspect` read tool gives agents the same. Both need the new `search.manage` permission, which `search.rebuild` now asks for instead of `schema.manage`. Superusers see "searchable" under a field's label in the page editor when its text goes into the index. See [Making fields searchable](/basics/templates-and-fields#making-fields-searchable) ([ADR-0120](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0120-the-admin-shows-what-the-search-index-holds-and-rebuilds-it)).
- The "Searchable" checkbox on a template without a URL now says that site search leaves its pages out unless it names the template, and that the admin's search still finds them. Before, it said site search found them. See [Making fields searchable](/basics/templates-and-fields#making-fields-searchable).
- The admin's search box says "Search pages…". The hint below it still shows how to search with a selector.

### Admin

- **Choose the admin's address.** `php artisan lynx:admin-path admin` moves the admin to `/admin`, for a site that needs `/lynx` for a page of its own, and `--random` moves it to a path nobody guesses. The command writes `LYNX_ADMIN_PREFIX` to `.env` and refuses a path a page uses. A path that is empty or not a URL path, such as `back office`, now stops the app with a message that says what to set; before, an empty one put the admin's screens over the site's URLs. `lynx:doctor` warns about pages a route hides from visitors. See [The admin's address](/admin/#the-admin-s-address) ([ADR-0122](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0122-the-admins-path-is-chosen-per-site-checked-and-never-hides-pages-silently)).
- **Branding for dark mode.** Settings › General has a Dark mode part: a logo, a sign-in background and an accent that dark mode shows instead of the light ones, such as a white version of the logo. Each is optional and falls back to the light one, so nothing changes until you set them. The preview shows the sign-in card in both modes. Text on these colors stays readable by itself, white or near black. `admin.branding` takes `logo_dark`, `background_dark`, `accent_dark` and `remove_logo_dark`, and the config has `branding.*_dark` keys. The colors now come from a small stylesheet in the page instead of a style attribute on `<html>`; they still win over themes and your own stylesheets.
- **Arrange the home screen in code.** Every stat, button and panel has a key, and `HomeScreen::remove()` and `HomeScreen::move()` take out or move any of them, Lynx's and the modules' too, whichever service provider runs first. The lists of drafts, scheduled changes and recent changes are now panels (`drafts`, `upcoming`, `recent`), and a panel goes in the main column or, with `column: HomeScreen::SIDE`, in the side column. `panel()` takes a `key` (the view's name when left out). The forms module's panel moved from order 20 to 30, and Lynx's lists sit at 10 and 20, so a module panel with an order of 20 or less now shows among them instead of below. See [Arranging the home screen](/admin/extending#arranging-the-home-screen), with an example of a panel that shows the weather from Open-Meteo without slowing the home screen ([ADR-0123](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0123-the-home-screen-is-arranged-in-code-by-key)).
- **Hints:** `<x-lynx-admin::hint>` puts a help icon beside a heading or a label, with a short explanation that opens on hover, keyboard focus or a tap. The editor's Settings tab uses one to explain how cleared URL names fill again. Modules and apps can use it in their own screens. See [Hints](/admin/extending#hints).
- Clearing a page's URL name in the editor's Settings tab and leaving the field fills it again: from the title in the default language, and in another language from that language's title, or the default name when the page has no title there. A refilled default name also replaces the copies of the old default name in languages without a title of their own; names typed by hand there stay. The new names are saved with the others.
- Help text under a field is a step smaller (13px) than the field's own text everywhere in the admin, so a field and its note read as two things. Modules give their own field help the `lynx-field-help` class to match. See [Help under a field](/admin/extending#help-under-a-field).

### Changes and fixes

- Changed: `!=` on a translatable field is now the exact opposite of `=`, as on shared fields. `summary!=Draft` also finds pages without a summary, which it used to leave out, and it now uses the field table's index. Add `summary!=` to keep only pages with a summary (#194, [ADR-0121](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0121--on-a-translatable-field-is-the-exact-opposite-of-)).
- Fixed: the editor's Settings tab previewed the wrong URL for a language in which a parent page was never published, without the language's prefix, and said the current URL would redirect when it would not. The preview now follows the rule saving uses: the language's prefix, then each parent's name in that language or its default name. A hint beside that URL names the parent and says to publish it in that language.
- Fixed: dropping files on an image or file field's upload zone did nothing; only choosing them worked, though the zone said "or drop them here". Dropped files now upload like chosen ones, and a field that holds one file takes the first one dropped (#223).

## 0.1.47

Released November 15, 2026. Two fixes: building a draft again with a settings page, and `lynx:schema:apply --force` on a fresh install. Nothing to do after updating, and no database changes.

- Fixed: building a draft a second time failed when it creates a page whose template has no URL, such as a settings page, with "Template [site-settings] is a singleton and already has a page". Such a page has no path of its own, so the draft now finds it by its parent and name, and keeps it as it is.
- Fixed: `lynx:schema:apply --force` on a freshly installed site deleted what the installer made, such as the `title` field and the `home` template, and then failed. Apply matches those by name when their uuids differ from the files', but the deletes only compared uuids. An item matched by name now counts as in the files.

## 0.1.46

Released November 14, 2026. A shared field can be made translatable, and drafts can translate choice options and keep the translations made in the admin. Nothing to do after updating, and no database changes.

- A draft can translate a choice field's options: `options: {Beginner: {pt: Iniciante}}` gives each option's label in the default language and its translations, and `--from-site` writes translated options that way. An option the site has keeps its translations when the draft gives its label in one language only, so options translated in the admin survive building a draft again; before, the draft replaced them. See [Drafting the schema](/basics/templates-and-fields#drafting-the-schema) ([ADR-0116](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0116-drafts-are-a-short-way-to-write-schema-compiled-into-the-schema-files)).
- **Make a shared field translatable** from its screen in the admin, with `lynx()->fields->makeTranslatable()`, or with the `fields.make_translatable` action. Every value becomes the default language's, on pages, drafts and repeater and matrix items, and other languages fall back to it until translated. Revisions and content packages saved before read their values the same way. `lynx:schema:apply` and drafts now make a shared field translatable when the schema file or draft says so; making a translatable field shared is still refused. See [Making a field translatable](/basics/templates-and-fields#making-a-field-translatable) ([ADR-0118](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0118-a-shared-field-can-be-made-translatable-and-never-the-other-way)).

## 0.1.45

Released November 14, 2026. Drafts make text, textarea and URL fields translatable unless told otherwise, as the admin does. Nothing to do after updating, and no database changes, but a draft that defines a new field needing one value in every language now says `translatable:false`.

- A draft makes text, textarea and URL fields translatable unless they say `translatable:false`, as the admin does on a site with one language. Before, a field was shared unless marked `translatable`, so a draft built on a site with one language left fields that could never be translated once a language was added. Fields the site has keep their choice, so drafts you have built still build without changes. A new text field that must have one value in every language, such as a product code, now needs `translatable:false` in the draft. `--from-site` writes `translatable:false` where needed, and no longer writes `translatable`. See [Drafting the schema](/basics/templates-and-fields#drafting-the-schema) ([ADR-0116](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0116-drafts-are-a-short-way-to-write-schema-compiled-into-the-schema-files)).

## 0.1.44

Released November 13, 2026. Drafts can create pages, and write views for templates they change, such as the home template. Page fields say when there are no pages to choose yet, and never offer the page being edited. Nothing to do after updating, and no database changes.

- A draft can create pages: list them by URL path under `pages`, with a title, a template and any field values. They are created unpublished after the fields and templates, everything else empty; required fields need a value, and a path the site has is left alone. See [Drafting the schema](/basics/templates-and-fields#drafting-the-schema) ([ADR-0116](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0116-drafts-are-a-short-way-to-write-schema-compiled-into-the-schema-files)).
- Fixed: a page field shown as checkboxes, radios or a select was an empty box when the templates it allows had no pages yet, as on a new site. It now says so, naming the templates: "No Project pages yet. Add one, then choose it here."
- A page field no longer offers the page being edited: a project's related projects leave the project itself out, in the search picker and in checkboxes, radios and selects.
- Fixed: `lynx:draft` wrote views only for templates it created, so a draft that filled in `lynx:install`'s `home` template left it without a view. It now writes a starting view, and block views, for every template with a URL it creates or changes that has none. Views that exist are kept, and `--force-views` still replaces only new templates' views.

## 0.1.43

Released November 13, 2026. Fixes a crash when creating a page on a template without a title, such as site settings, and makes drafts gentler: fields only named on a template keep their settings there, and matrix block types get starting views. Nothing to do after updating, and no database changes.

- Fixed: creating a page whose template has no `title` field, such as a site settings template, without typing a URL name failed with "Template [site-settings] has no field [title]". The name was derived from the title without checking the template has one. The New page screen now asks for the name under its input instead.
- The field form chooses a page or page table field's templates with the same template chooser as a template's family lists (search by label or name, remove with one click), where it took template names as comma separated text. Field type settings mark template names with the JSON Schema format `lynx-template` (`SettingFormats::TEMPLATE`), so a module's own settings get the chooser too, and MCP clients see what the strings hold.
- `lynx:make:view` and `lynx:draft` write a starting view for each block type of a template's matrix fields, at `templates/fields/{field}/{type}.blade.php` where `@matrix` looks, with the type's fields read from `$block`. `lynx:make:view` keeps block views that exist unless you add `--force`, fills in the missing ones even when the template's view exists, and skips them with `--no-blocks`; a draft only writes missing ones. See [Matrix blocks](/basics/views#matrix-blocks).
- A draft that only names a field on a template the site has keeps that field's settings there (label, description, tab, width, required), so adding a field to a template no longer drops the others' settings, such as the SEO fields' tab. Set a setting in the draft to change it, or to `null` to clear it. See [Drafting the schema](/basics/templates-and-fields#drafting-the-schema).

## 0.1.42

Released November 13, 2026. Drafts build templates and fields from a short YAML file, schema editing off now locks the schema for agents and MCP too, and the admin gains a Home screen, Page Finder and keyboard shortcuts. Run `php artisan lynx:migrate` after updating: Page Finder keeps saved searches in a new table, and apps whose users live in a table not named `users` get the language column. Read the [upgrade guide](/prologue/upgrade#from-0-1-41-to-0-1-42) if you export with `--without-files` or set `LYNX_ADMIN_SCHEMA_EDITING`.

- Schema editing off now locks the schema for everyone but commands: the actions that change templates, fields and languages refuse people, MCP clients and the agent, at any depth, where before only the admin's screens were read only. The setting moved to core as `lynx.schema_editing` (`LYNX_SCHEMA_EDITING`; the old env name is still read), so it works without the admin. Actions say they change the schema with `changesSchema()`. See the [upgrade guide](/prologue/upgrade) ([ADR-0117](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0117-schema-editing-is-a-core-setting-enforced-by-the-action-runner)).
- **Drafts.** Describe fields and templates in a short YAML file and build them with `php artisan lynx:draft`, with a starting view for each new template, in one transaction. `--dry-run` shows what would change, `--from-site` writes the site's schema as a draft, `--json-schema` lets editors check a draft as you type, and the `schema.draft` MCP tool lets an agent build one after showing you the plan. See [Drafting the schema](/basics/templates-and-fields#drafting-the-schema) ([ADR-0116](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0116-drafts-are-a-short-way-to-write-schema-compiled-into-the-schema-files)).
- `lynx:export` leaves media files out unless you add `--with-files`, since copying a large site's media can take long and weigh gigabytes. `--without-files` is gone. See the [upgrade guide](/prologue/upgrade).
- `lynx:backup` says after each run that it holds content only, not a database backup.
- `lynx:templates` and `lynx:fields` list the site's templates and fields first, and those Lynx and its modules own (menus, forms, trash, SEO, sitemap and page cache settings) in a second table with their owner. With `--json`, each row has an `owner`, `null` for the site's. Their tables wrap long cells to fit the terminal, where a field used by many templates made every line wider than the window.
- Which module owns a template or field is now known to core, with or without the admin: modules register it on `LynxCms\Core\Schema\SchemaOwners` from their service provider ([ADR-0115](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0115-core-knows-which-schema-belongs-to-lynx-and-its-modules)). The admin's `SchemaOwners::register()` still works, forwards to core, and is deprecated.
- **Page Finder**: conditions on a choice field pick one of its options. **Is not**, **is blank**, and **is off** conditions on a field now find only pages whose template has the field, where they also listed every page of other templates. **Columns** adds up to 6 fields to the results, as short text; a search's link, saved copy, and CSV export keep them. See [Page Finder](/modules/finder#the-results).
- Fixed: in dark mode, the admin's native controls (checkboxes, date pickers, and scrollbars) stayed light. The dark theme now sets `color-scheme: dark`.
- The page table input shows an on and off field as Yes or No, a single page reference as the page's title, and a date in the admin language's format (with the time only when the field keeps one).
- Fixed: a deleted superuser still counted as one, because Lynx keeps their roles after the app deletes the account. With another superuser left, Lynx let that superuser's role go and nobody could manage roles any more. Only superusers whose account still exists count now, for that check and for the hints that say a site has no superuser yet. See [Users](/deeper/users#deleting-a-user).
- An action that meets a database deadlock or serialization failure runs again from the start, up to three times, when it opened the outermost transaction, as `DB::transaction($callback, attempts: 3)` does. A failed try leaves no writes, changes or events behind. Inside a transaction of your own, the error reaches your code as before.
- Page cache warming and the static export start each page with fresh request scoped services and route controllers, as Octane does between requests, so nothing one page loaded can show on the next.
- Fixed under Octane: page password checks for signed in editors kept the page loader and permissions of the first request the worker served.
- The admin's merged class cache keeps at most 1,000 entries, so it no longer grows for the life of an Octane worker.
- Admin screens check access the same way: `AdminAccess::authorizeScreen('permission')` checks the admin gate and then the permission, and `authorizeSuperuser()` does the same for superuser screens. Modules can call them from a Livewire component's `boot()`. See [Extending the admin](/admin/extending).
- With Laravel's own translation loader, the translator's loader is still a `FileLoader` after Lynx widens it to regional locales, for packages that check.
- Fixed: **View page** on an unpublished page answered 404, even for superusers. Signed in users who may view a page in the admin now see it on the site before it is published, with a bar saying so; visitors still get 404, and the page is never cached or indexed ([ADR-0113](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0113-signed-in-users-who-may-view-a-page-see-it-on-the-site-before-it-is-published)).
- The page editor's **Save** works as before: a published page's changes go live at once, and it never publishes. A **Publish** button shows beside it when there is something to publish: on an unpublished page it saves and publishes in one step (no trip to the Settings tab), and while a draft waits it publishes the draft. The menu beside the last button saves or publishes and then goes back to the page tree, opens the page on the site, opens a new page under the same parent, or opens the next page; it also keeps **Save as draft** and **Review changes**. The separate **Publish draft** button is gone. See [The admin](/admin/).
- Status changes that apply at once (in the page tree, the Children tab and the Settings tab) and the SEO screen's per-template switch now show a notice with the new state, such as "Page unpublished".
- **Page Finder** (`lynxcms/finder`), a new free module: **Find pages** in the admin searches every page by its fields, template, status, place in the tree and dates. Conditions sit in groups that match all or any of them, and groups combine the same way. Results link to the editor, the search lives in the address bar, and the selector it makes is shown with a copy button. Searches can be saved, and shared with the new `finder.share` permission ([ADR-0111](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0111-saved-finder-searches-are-rows-owned-by-one-user-shared-with-a-permission)); ticked results can be published, unpublished, hidden, shown or trashed together; and every result exports as CSV. Open it with `g` then `q`. See [Page Finder](/modules/finder).
- Selectors take **OR groups**: `(price<20), (price>=50, summary%=advanced)` matches either group, and groups sharing a name (`cost=(…), cost=(…)`) form sets that must each match. One level deep. See [Either one condition or another](/basics/selectors#either-one-condition-or-another) and [ADR-0110](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0110-selectors-take-or-groups-one-level-deep).
- `lynx:doctor` checks that the middleware Lynx runs on every request (and the page cache's, with `lynxcms/cache`) was added. An app whose HTTP kernel is not Laravel's own could not take it and lost it without a word; the check now names the line to add in `bootstrap/app.php`. See [Checking a site](/reference/artisan#checking-a-site).
- Fixed: apps whose user model keeps users in a table not named `users` never got the `lynx_language_id` column, so a signed in user's language choice was forgotten when their session ended. A new migration adds it to the user model's table; run `php artisan lynx:migrate`.
- `lynxcms/media` now requires `intervention/image` 4.2 or later, the version Laravel 13's image processing asks for, and `lynxcms/admin` declares `laravel/passkeys`, which it uses directly.
- Fixed: with laravel/ai 1.4 or later, an agent run that passed `lynx.ai.plan_seconds` carried on, because tool errors now go back to the model instead of ending the run. The run now stops when the agent answers, keeps nothing, and throws `PlanTookTooLong` as before; every tool call after the time is up fails without writing.
- Fixed: screens opened through an in-admin link that loads without a full page reload (a menu from the Menus screen, a child from the Children tab) kept the light theme in dark mode until reloaded.
- The **Menus** screen is a list of menus, and each menu opens on a screen of its own: the item form sits in a panel beside the tree instead of below it, rarely needed item options fold under **More options**, and the title, CSS classes, the Blade tag (with a copy button), **Rebuild** and **Delete** move to a **Settings** tab. **New menu** opens a dialog. Old links (`menus?menu=3`) still lead to the menu. See [Menus](/modules/menus).
- **Keyboard shortcuts** in the admin: `?` lists them, `/` searches, `g` then a letter opens a screen (`g h` Home, `g p` Pages and the rest), and `[` and `]` step through the page editor's tabs. Modules give their screens a letter with `Navigation::add(shortcut:)`. See [Keyboard shortcuts](/admin/#keyboard-shortcuts).
- Empty lists say what would be there and how it gets there, with the action that adds the first one (a new field, a new role), and lists a filter emptied offer to clear it (Fields, the forms inbox). Modules use the same `<x-lynx-admin::empty-state>`. See [Extending the admin](/admin/extending).
- The admin opens on a **Home** screen: a welcome with today's date and buttons for common tasks, stats (pages, pages not published, languages, form submissions), the pages with a draft, the next scheduled changes, the pages changed last and the newest unread submissions, each limited to what the user may view. Each list's heading opens the page tree's filter, which a link can now open (`/lynx/pages?filter=drafts`). Modules and apps add stats, buttons and panels with `HomeScreen`. See [The admin](/admin/) and [The home screen](/admin/extending#the-home-screen).
- Fixed: `LYNX_TRAILING_SLASH=1` (and `value="true"` in `phpunit.xml`, which arrives as `"1"`) now turns trailing slashes on; only the word `true` did before. A site that published `config/lynx.php` should cast the value there too: `(bool) env('LYNX_TRAILING_SLASH', false)`.
- Text fields and plain or Markdown textarea fields with a `max_length` show a character counter under the input in the page editor, such as 48/60, red past the limit.
- **Duplicate a field** from the Fields screen, or with `lynx()->fields->duplicate()` (the `fields.duplicate` action): a new field with the same type, labels, translation and settings under a new name. See [Duplicating a field](/basics/templates-and-fields#duplicating-a-field).
- A template's **Family** lists (child, parent and switch templates) are chosen with a search by label or name instead of a checkbox per template, which grew unwieldy on sites with many templates.
- The page editor's header is shorter: **SEO preview** now shows on the SEO tab, below the fields, and the template name and **Add child page** are gone (add a child from the **Children** tab or the page tree). The **Settings** tab links to the page's template, in a new browser tab, for those who manage templates. Modules can add views below a tab's fields (`AdminSlots::editorTab()`). See [Extending the admin](/admin/extending#below-a-tab-s-fields).
- Menus keep site pages out: menu items only hold menu items, and menus only menu items (template family rules), so moving a page under a menu item is refused everywhere, as it would take the page off the site. Sites get the rules the next time a menu is saved. Page searches in the admin now say where a page without a URL lives, such as "in Main navigation".
- In debug mode, a page whose template has no view says which view to create and how to start it with `lynx:make:view`. See [Views](/basics/views#how-a-page-is-rendered).
- `php artisan lynx:templates` and `lynx:fields` list the schema like `route:list`: templates with their pages, fields and views, a template's fields in order, and every field with where it is used. `--json` is for scripts and agents. See [Artisan](/reference/artisan).
- `php artisan lynx:ide-helper` writes `_ide_helper_lynx.php`, so PhpStorm and VS Code autocomplete `$page->field` and `$item->field` with the types `lynx:phpstan` gives them. See [Autocomplete in your editor](/deeper/custom-field-types#autocomplete-in-your-editor).
- `php artisan lynx:make:view` writes a starting view for a template, with each field printed the way its type reads; `--all` writes the missing ones. See [Views](/basics/views#starting-a-view).
- `php artisan lynx:doctor` looks for problems in a site's setup and structure: templates whose pages have no view, unused fields, orphaned values, a scheduler that does not run and a missing `storage:link`, each with a fix. It fails on errors, so deploy scripts can stop on one; `--json` is for scripts and agents. Modules add their own checks (`DoctorChecks`). See [Artisan](/reference/artisan#checking-a-site).
- **Duplicate** a page from the page tree or its Settings tab, alone or with the pages below it (`lynx()->pages->duplicate()`, the `pages.duplicate` action). The copy starts unpublished with **[Copy]** before its title, gets its own copies of images and files, and references between copied pages point at the copies. See [Publishing](/basics/publishing#duplicating-a-page).
- Pages with children have a **Children** tab in the page editor: search, filter by status, drag to reorder or sort them all by title or date (`lynx()->pages->sortChildren()`, the `pages.sort-children` action), and publish, hide or trash children one at a time or several at once, or move several under another parent. See [The admin](/admin/).
- A template's section can be copied to other templates, with its fields and their settings: the copy button on a section in **Settings › Templates**, or `lynx()->templates->copySection()`. A template that already has one of the fields can get renamed copies of them instead. See [Copying a section to other templates](/basics/templates-and-fields#copying-a-section-to-other-templates).
- Fixed: `LYNX_PAGE_CACHE=1` now turns the page cache on, and `LYNX_FRAGMENT_CACHE=0` turns the fragment cache off, as does `LYNX_PAGE_CACHE_DEBUG` for its headers. Only the words `true` and `false` worked before. A site that published `config/lynx-cache.php` should cast the three values there too, such as `(bool) env('LYNX_PAGE_CACHE', false)`.

## 0.1.41

Released November 6, 2026. Rich text fields can turn on extra tools and show their HTML, and Review changes understands drafts. Nothing to do after updating, and no database changes.

- Rich text fields can turn on extra editor tools in their settings: superscript and subscript, underline and highlight, code and code blocks, a horizontal line and text alignment. All are off by default. See [`textarea`](/basics/field-types#textarea).
- Rich text fields have an **HTML** button: it shows the field's markup to read or edit. What you type there is saved as is, cleaned like any rich text; back in the editor, markup the editor doesn't know goes once you edit the text there.
- **Review changes** shows rich text formatted, with **Show HTML** to compare the markup.
- **Preview** in the page editor is one button for the default language, with the page's other languages in its menu.
- **Review changes** with a draft open lists what the draft, with any edit not saved yet, would change on the live page, and offers to publish it. Before, it only looked at unsaved edits, so a saved draft had "no changes to review".
- A language's settings screen names the language in its heading and breadcrumb (Languages › Español), or gives its code when it has no name.
- **Fix:** with a module that ships its own admin stylesheet (such as the translate module), the admin's sidebar could disappear: the module's copy of a class like `hidden` overrode the admin's `md:flex`. `module.css` now puts a module's classes below the admin's. Module authors rebuild their stylesheet against 0.1.41.
- **Fix:** a language's **Falls back to** list showed the default language twice, as "The default language" and by name. It now shows it once: "The default language (English)".
- **Fix:** the admin's input style (fill or inset, under appearance) now also applies to native fields styled with BlatUI's classes (`blat-input`, `blat-textarea`, `blat-select`), which most admin screens use, not only to the form components. A few controls with classes of their own now use BlatUI's.

## 0.1.40

Released November 5, 2026. Modules in their own repositories can style their admin screens, and keep the site's look. Nothing to do after updating, and no database changes.

- Modules in their own repositories can ship an admin stylesheet: build it from `resources/css/module.css` and register it with `AdminAssets`. It follows the site's appearance settings and branding. See [Styles for your screens](/admin/extending#styles-for-your-screens).

## 0.1.39

Released November 5, 2026. Machine translation reaches pictures' descriptions, form options and template texts, and modules can wrap every translation provider. Nothing to do after updating, and no database changes.

- `TranslationProviders::extend()` wraps every translation provider, so a module can count characters or pass a glossary to all of them. Providers get documented options: `glossary`, `formality` and `context`, which the `laravel-ai` provider now follows.
- `pages.translate` also fills the texts inside a page's values that have none in the target language: a picture's description, a form question's options, and the page's own template texts. A template text whose translation loses a placeholder is left for a person. Field types holding texts per language implement `HasTranslatableTexts`.
- `PageStrings::untranslated()` lists a page's or the site's template texts with no text in a language yet, and modules can add components to the Site texts screen with `AdminSlots::SITE_TEXTS_HEADER`.

## 0.1.38

Released November 5, 2026. Find the pages whose machine translations are outdated, and read what each page tree filter finds. Nothing to do after updating, and no database changes.

- The selector clause `has_outdated=pt` finds pages with a machine translation into Portuguese whose source text has changed, on the page or in its draft. A field can no longer be named `has_outdated`.
- The page tree's filters explain themselves: hover over one, or focus it, to read what it finds.
- Modules can add filters to the page tree's Details view with `TreeFilterRegistry`, each with an optional hint. See [Extending the admin](/admin/extending#page-tree-filters).

## 0.1.37

Released November 5, 2026. Translation into drafts, with a choice of provider, and a way to tell when a machine translation's source has changed. Modules can add buttons to the page editor. Run `php artisan lynx:migrate` after updating.

- `pages.translate` can write into the page's draft (`draft: true`), so an editor reviews machine translations before visitors see them, and can name the provider to use (`provider:`). Providers register by name in `TranslationProviders`; `lynxcms/ai` registers `laravel-ai`. See [Translation](/ai/#translation).
- A dry run of `pages.translate` no longer calls the provider: it says how many texts and characters it would send, so checking costs nothing.
- `LynxCms\Core\Support\Value` is now public API.
- A machine translation now knows when the text it was translated from changes: `lynx()->pages->translationStates($page, 'pt')` says, for each field, who wrote it and whether it is outdated. Run `php artisan lynx:migrate`: the value metadata gains two columns. See [Translation](/ai/#translation).
- Modules can add their own Livewire component to the page editor's header with `AdminSlots`, and tell the editor to reload a draft they changed with `lynx-draft-changed`. See [A button in the page editor](/admin/extending#a-button-in-the-page-editor). A view under each field, in each language, goes in `AdminSlots::EDITOR_FIELD` with `addView()`.
- **Fix:** publishing a draft in the page editor failed with "Unable to resolve dependency [int $revision]", and restoring a revision kept the old values in the editor's form. Both now tell the editor the page's new revision, and a restore reloads the fields.
- **Fix:** a machine translation saved into a draft (`pages.save_draft` with `origin`), or already on the page, became a human value once the draft was published. Publishing now keeps each value's origin, so a later translation may still replace it and human text stays protected. A person's edit in the draft still publishes as human.

## 0.1.36

Released November 3, 2026. Rolling migrations back in development works on PostgreSQL and MySQL again, and many more of Lynx's commands and actions are tested. Nothing to do after updating, and no database changes.

- **Fix:** rolling back every migration in development (`migrate:reset`, `migrate:refresh`) failed on PostgreSQL and MySQL: the admin's sign-in migration left the `passkeys` table it creates, whose key on `users` stopped the app's users migration. It now removes the `passkeys` table and the two-factor columns it added, and leaves them when the app's own Passkeys or Fortify migration made them. A test now runs every migration down and up again on SQLite and PostgreSQL. The [upgrade guide](/prologue/upgrade#updating) says to restore a backup instead of rolling back on a live site.

## 0.1.35

Released November 3, 2026. A clearer admin sidebar, a template's field list without module fields, and full size pictures in the images field. Nothing to do after updating, and no database changes.

- **The current screen stands out in the sidebar.** Its link is tinted with the admin's accent color instead of a gray close to the sidebar's own, and the blue mark at its end is gone. Hover keeps the light gray, so the two no longer look alike. A theme can change the tint with `--lynx-sidebar-active-mix`.

- **Fix:** a template's **Add a field** list offered the fields modules keep for themselves (`menu_*`, `form_*`, `seo_*`, the page cache's and the sitemap's). It now offers the site's own fields only, and adding a module's field is refused. Fields already on a template, such as the SEO fields, stay.

- **Zoom a picture.** Each picture in an images field has a zoom button that opens it uncropped, at the largest size the screen allows. It also works on fields the editor may only look at.

## 0.1.34

Released November 2, 2026. One query fewer on most pages. Nothing to do after updating, and no database changes.

- **The home page is found once per request.** `lynx()->pages->get('/')` looked its id up every time, and a layout and the SEO module both ask for it on every page. The id is now kept until the next action.

## 0.1.33

Released November 2, 2026. Pages read well in Tinkerwell, `dump()` and `dd()` too. Nothing to do after updating, and no database changes.

- **Fix:** Tinkerwell, `dump()` and `dd()` still printed every template and field of the site with a page, about 2,000 lines for one page. 0.1.32 only reached tinker, whose casters Tinkerwell doesn't read. A page no longer holds a way to the loader and the registries, so every dumper stops at the page: about 90 lines, its properties and then its own data by language.

## 0.1.32

Released November 2, 2026. Pages read well in tinker. Nothing to do after updating, and no database changes.

- **Pages read well in tinker.** A page shows its own data: its names, the values loaded so far by language, and the fields not loaded yet. Before, it also printed the loader it keeps for those fields, with every template and field of the site. `var_dump()` and `print_r()` show the same. Tinkerwell, `dump()` and `dd()` still printed the loader; 0.1.33 fixes that.

## 0.1.31

Released November 2, 2026. Cached fragments and translated fields cost less to read. Nothing to do after updating, and no database changes.

- **Cached fragments cost one cache read.** A `@lynxCache` block already in the cache also read the cache's revision, which only a block that renders needs. On the corporate starter's home page, with the cache store in the database, that was 10 of its 70 queries.

- **Translated fields read faster.** Since 0.1.22, reading a translatable field worked out the language's fallback chain twice, building it from scratch each time. The chain is now kept for the request, which halves the cost of a read and brings the workbench's course list back to about 35 ms over HTTP, from 38.

## 0.1.30

Released November 2, 2026. Rendered pages run fewer queries, and forms can load when visitors reach them. No database changes. The [upgrade guide](/prologue/upgrade) says what to check.

- **Page fields check their pages together.** Showing visitors the pages a page field picks cost two queries for each of those pages: one for the pages above it, one for the trash. It now costs none while no unpublished page has children, and one otherwise. The corporate starter's home page lost 43 queries.

- **Templates share their fields.** Each template built its own copy of every field it uses. There is now one copy of each field, so the corporate starter loads 117 models instead of 307, and its templates in 0.5 ms instead of 6.7.

- **The SEO settings stay in the cache.** Every page read about ten fields of the SEO settings page. They are now kept in the app's cache, one copy per host and language, until the settings page, a language, a field or a template changes ([ADR-0098](https://github.com/LynxCMS/lynxcms/blob/main/documentation/ADRs.md#adr-0098-seo-keeps-the-site-settings-in-the-cache-until-they-change)). A save in the admin still shows on the next page.

- **Forms can load lazily.** `<x-lynx-form :form="$page->form" lazy />` renders a placeholder and loads the form once the visitor scrolls to it. The tag now always hands the form the page's language, so a lazy form loads in it too.

- With the first three, the corporate starter's home page runs 73 queries instead of 129, and renders in 50 ms instead of 58 on SQLite, 84 instead of 103 on PostgreSQL.

- The Server capacity page is now [Deployment](/deeper/deployment), with a Performance section measured on the corporate starter: keep sessions in files on SQLite (four to six times as many pages a second with 10 visitors at once), cache the configuration, and keep the cache store out of the database. The installation guide asks for file sessions on SQLite.

## 0.1.29

Released October 31, 2026. Forms can take a single file again. No database changes.

- **Fix:** a form's file field that takes one file, the default, could not be sent. Visitors read that the field "must be an array". Fields that take several files were not affected.

- **Fix:** errors on a file or a checkbox showed the form's key, such as `data.cv.0`. They now name the field by its label.

- The installation guide has a section on [the queue worker](/getting-started/installation#the-queue-worker): form emails wait in the queue until one runs.

## 0.1.28

Released October 31, 2026. New sites start on a plain page template. No database changes. The [upgrade guide](/prologue/upgrade) says what to check.

- **A template for a site's first pages.** `lynx:install` creates `simple-page`, with only a title, and the New page screen preselects it until a parent has pages of its own to go by.

- **Fix:** the first page on a new site defaulted to the `not-found` template. That template is no longer offered for new pages.

- The installation guide says when to run `storage:link`, and the meeting rooms guide links its [live demo](https://meeting-rooms.lynxcms.org/).

## 0.1.27

Released October 31, 2026. A security release for sites with roles limited to some templates or branches: update soon. Sites whose editors all have full page rights are not affected. No database changes. The [upgrade guide](/prologue/upgrade) says what to check.

- **Site texts need rights on the home page.** `strings.save` checked only the page it named, so a role limited to a branch could change site texts through MCP or the agent. It now needs `pages.edit` on the home page, as the Site texts screen always did.

- **The link dialog keeps to what the editor may view.** A crafted request could read titles, URLs, headings and file names of pages outside a role's scope, including unpublished ones.

- **The Cache tab stays on its own page.** A crafted request could read another page's status and stored URLs.

## 0.1.26

Released October 31, 2026. The admin and every module now speak the editor's language, with English and Portuguese included. No database changes. The [upgrade guide](/prologue/upgrade) says what to check.

- **The admin in each editor's language.** Open the menu with your name in the sidebar and pick a language under **Language**. The choice belongs to the account, so a Portuguese editor can work on an English site. Editors who haven't chosen see `LYNX_ADMIN_LOCALE`, or the app's locale when that is empty. See [The admin's language](/admin/#the-admin-s-language).

- Every screen is translated: sign-in, the sidebar, the page tree and editor, fields, templates, languages, roles, users, and the menus, media, SEO, sitemap, page cache, static export, forms and page password modules.

- To offer another language, list it in `lynx-admin.locales` and add its files in `lang/vendor/lynx-admin/{code}`. Any line of Lynx's wording can be reworded the same way, and each module has a folder of its own, such as `lang/vendor/lynx-forms`.

- Modules can pass translation keys, or plain text as before, to `Navigation`, `EditorTabs` and `FieldKinds`. `FieldKinds::groupLabel()` names a group in the admin's language.

- The invitation email goes out in the language of the person who sends it.

- The dropdown menu's **Menu** and **Close** buttons ship in Portuguese, and your own `lang/{code}.json` still rewords them.

- Field and template labels still follow the language pages are edited in, and validation errors from actions stay in English, since agents read them too.

- **Fix:** page settings said "the current URL will redirect" on every page. It now says so only when the name changes.

- **Fix:** the Site texts screen showed "Text" where it meant to show the `@string('key', 'Text')` example.

- The training starter's `composer setup` links the storage folder, so a first uploaded photo no longer shows as a broken image, and the starter asks for PHP 8.5.

## 0.1.25

Released October 28, 2026. Page fields hold as many pages as each use allows, in the order editors set, and check their templates on every save. Drafts can go live at a set time, and selectors leave out pages without a URL. No database changes. The [upgrade guide](/prologue/upgrade#from-0-1-24-to-0-1-25) lists two things to check.

- **Selectors leave out pages without a URL**, such as hero slides, promos, forms and settings pages, unless they ask for them: by naming their template, by reading below such a page (`children()` of a slide branch), by `id=`, or with `include=no_url` or `include=all`. A site search no longer finds a slide that links nowhere. See [Pages without a URL](/basics/selectors#pages-without-a-url) and the [upgrade guide](/prologue/upgrade).

- **Drafts can go live by themselves.** `lynx()->pages->schedule($page, publishDraftAt: ...)`, the `pages.schedule` action's `publish_draft_at`, or the new **Publish the draft at** field in the Settings tab sets when a page's draft is published. The scheduler publishes it as an editor would, and the page's activity says "Published the draft on schedule". See [Scheduled publishing](/basics/publishing#scheduled-publishing).

- Page fields take `min` and `max`, as repeaters and matrices do: "at most 8 cards", "at least 2 related courses". Saving more or fewer fails with "Pick at most 8 pages.", from the admin, the API, MCP and the agent alike, and the admin's page search steps aside once the field is full. A template, or a block type of a matrix, can set its own `min`, `max` and `templates` for a page field, so one `cards` field holds 4 pages in one section and 8 in another; repeaters and matrices take a template's own `min` and `max` too. See [Field Types](/basics/field-types#page).

- In the admin, the pages a page field holds are a list editors put in order: drag a page by its handle, or move it with the arrows beside it. Templates read them in that order, as before.

- A page field's `templates` now holds on every save, not only in the admin's picker: a save that adds a page of another template, from code, the API, MCP or the agent, fails with "Pick pages that use course: [news] uses newsroom.". Pages a field already holds stay, so narrowing `templates` later never blocks an unrelated save. Page tables work the same way; before, they refused a save that kept an item of a template the field no longer listed.

- `PageArray::publishedIn()` keeps the pages published in the visitor's language, or in one you name, for pages that feature others per market. Lists, searches and page fields keep the others and link to their default-language address; menus leave them out. See [Languages](/basics/languages#urls).

- **Fix:** a page taken offline in one language linked to its address in that language, which answered 404, from lists and page fields in that language. It links to its default-language address, as a page never published there does.

- The example that stores a file from code on [Images and Files](/basics/images-and-files#storing-files-from-code) puts the stored entry in the file's `values` and starts from an empty list, so it runs as written. Before, it failed with "Each file needs its stored name".

## 0.1.24

Released October 28, 2026. A clearer admin: the Lynx logo and Geist, a page editor with a side panel and a two-button header, a Details view of the page tree, and rebuilt field and page cache screens. It requires Livewire 4.4.8, which fixes a security issue. No database changes. The [upgrade guide](/prologue/upgrade#from-0-1-23-to-0-1-24) lists two things to check.

- `lynxcms/admin` requires Livewire 4.4.8 or later, which fixes an authorization bypass in Livewire's `#[Authorize]` attribute ([GHSA-mhf7-xp6r-6qrc](https://github.com/advisories/GHSA-mhf7-xp6r-6qrc)). Lynx does not use that attribute, but your app's own components may. The update command in the [upgrade guide](/prologue/upgrade#updating) brings both.

- Lynx has a logo. Until a site sets its own name or logo, the admin's sign-in screens and sidebar show the Lynx mark instead of an "L", and browser tabs show the Lynx icon. Sites with their own branding look as before. See [The site's name, logo and colors](/admin/#the-site-s-name-logo-and-colors).

- The admin's default font is Geist, for headings too, instead of an Inter body and monospace headings. Set `LYNX_ADMIN_FONT=inter` and `LYNX_ADMIN_HEADING_FONT=mono` to keep the old look, or give headings any other font.

- The admin wears the Lynx mark's facet: the language tabs mark a field's state with a small slanted shape (filled, light or outlined) instead of a dot, and the sidebar ends the current screen's link with one. The sidebar takes a trace of the accent color.

- The page editor's header says under the title whether the page is published, hidden or unpublished, and marks a waiting draft with links to preview it. The live page and the links modules add (such as **SEO preview**) sit there too. On the right, at most two buttons: **Save** (or **Save draft**) with a menu holding **Save as draft**, **Review changes** and **Discard draft**, and **Publish draft** while a draft waits. The blue "You are editing a draft" box is gone; the header's **Draft changes** says it.

- The page editor puts every label above its field, and shows a panel beside the fields: publishing state, how much of the page each language has its own text for, and the latest activity. Templates with their own editor sidebar keep it instead.

- The page tree has a **Details** view beside the default one: each page's state in every language, its status and its last change, with who made it. Filters above it list the pages with a draft, the scheduled ones and those not yet in each language, with their counts. Each user's choice lasts for the session. Trees built on the page tree, such as the menu builder, keep the simple view.

- The page's activity, in the editor's panel and on its Settings tab, says what happened in plain words: "Changed Title (Português) and Summary", "Unpublished and locked the page", "Moved under Courses", "Published the draft". Module actions that save a page, such as a menu item or a form, and the scheduler's changes read the same way: "Published in Português on schedule". The scheduler now records, for each change it runs, whether it published or unpublished and in which language. A run that changes several pages files an entry under each page instead of only the first, and a run with nothing due no longer adds an empty entry to the log every minute. Your own actions can ask for the same with `logsActivityPerPage()`. Other module actions keep their own summary.

- Saving or discarding a draft now shows in the page's activity. Both were filed under the draft, which no screen lists.

- **Selectors find pages by state.** `status=unpublished` (or `hidden`, `locked`) finds pages with that status, `language!=pt` finds the pages not published in Portuguese yet, `has_draft=1` the pages with a draft waiting, and `has_schedule=1` the pages with a publish or unpublish date set. See [Finding Pages](/basics/selectors#status). `has_draft` and `has_schedule` are now reserved field names.

- **Field screens for people.** A new field starts with what it holds, in plain words and groups ("Paragraphs", "Blocks", "Repeater"), then its label, with the name templates use made from it. New fields start with their own text in each language; kinds that have none, such as numbers, are the same in every language. Each field's screen has tabs: a repeater's or matrix's fields or block types, **Preview** (the field as editors see it), **Field**, and **Limits and display**. Settings have labels of their own ("Longest text", "Editors write in"), formatters are switches, and the add button's text can be set in every language. Save is at the top, and Delete on the Field tab. Modules name their field types with `FieldKinds`; see [Extending the admin](/admin/extending#field-types-the-field-form-offers).

- The admin sets up matrix and repeater fields. A matrix's screen shows its block types as cards, each with its label, slug, block header and fields, and a picture of the block as editors will see it. Fields are added from the site's fields, or created on the spot, and sorted by dragging. Removing a block type that pages use asks first. Before, these settings were a single text box that could not hold them.

- Choice fields take a `default`: new pages and new repeater or matrix items start with that option chosen, from the admin, the API, MCP and the agent alike. Existing pages keep their values. In the admin, tick **Default** next to an option; a required select with a default no longer offers an empty option. See [Field Types](/basics/field-types#choice).

- The page picker shows the search box first and the chosen pages below it. Results float above the page, open upwards near its bottom, and can be reached with the arrow keys.

- The page cache screen has tabs: **Overview** (stored pages, in all and per template, and clearing), **Rules** (each template's rule summed up on its row, opening to edit it), **Page parts** (fragments, explained for site owners) and **Web server setup**. The tab stays in the address, so a link can open one.

- **Pages without a URL** (forms, settings pages) get a Settings tab that fits them: one **Name in templates** instead of a name and a published switch per language, one schedule for the whole page, no Hidden status and no old URLs. Pages a module manages, such as forms, no longer offer a template or parent to change. **Unique** shows only on pages without a URL that already have it, so it can be turned off: without a URL it only keeps other pages from the name. When a unique page without a URL holds a name, the refusal names it by its title instead of "/".

- The form setting **Members only, one answer each** is now **Signed-in visitors only, one answer each**, with help saying it needs visitor accounts. Installing the form builder again, or creating a form, brings the new wording to existing sites.

- **Fix:** a form with a name of its own in another language disappeared from that language's pages, since its key came from the name in the visitor's language. A form's key is now its default-language name everywhere; names already set in other languages stay, unused.

- The sentences under a field that explain a fallback ("visitors see the English value") are now translation hints, off by default. Turn them on under **Translation hints** in the user menu; each browser remembers the choice.

- The page tree's row actions are plain text, and **Unpub** and **Pub** read **Unpublish** and **Publish**.

- On a template's screen, the buttons that remove a field or a section work again.

- Listing a field that does not exist in a repeater, a matrix or a template fails with a message naming `lynx()->fields->add()`, not only the `fields.create` action.

- A matrix without block types, or a block type or repeater without fields, fails with "Add at least one block type." or "List at least one field." instead of naming the setting's path.

- The matrix example on [Field Types](/basics/field-types#matrix) creates its fields first, so it runs as written.

## 0.1.23

Released October 26, 2026. Run `php artisan lynx:phpstan` after updating if you use the PHPStan extension (see the [upgrade guide](/prologue/upgrade)).

- `lynx:phpstan` types text fields as they read: `TranslatableValue|null` for translatable fields and `SharedValue|null` for other texts and textareas, since empty ones read as `null`.

- PHPStan analyzes again after `lynx:phpstan` rewrites `lynx/phpstan/types.php`, instead of reporting fields you just added as undefined until `phpstan clear-result-cache`. This needs PHPStan 2.3 or later; older versions behave as before.

- `trans_choice()` on a language with a regional locale such as `fr-CA` reads the plural forms from `lang/fr`, and picks them with French plural rules. Before, it checked `lang/fr-CA` only and showed the fallback language's plurals, and a hyphenated locale always took the first form.

- Structured data for people takes `worksFor`: map it to `@organization` for the site's own organization, to a page field, or give `worksFor.name` and `worksFor.url`.

## 0.1.22

Released October 26, 2026. Nothing to run after updating. If your code reads other languages through a translatable field, see the [upgrade guide](/prologue/upgrade).

- **Friendlier commands in a terminal.** `lynx:superuser` checks the email and password as you type them. `lynx:import`, `lynx:export`, `lynx:find` and `lynx:ask` ask for a missing argument, `lynx:page-cache` without flags lets you pick what to do, and `lynx:import --prune` and `lynx:schema:apply --force` show what they would remove and ask first. Long commands (`lynx:backup`, `lynx:export`, `lynx:import`, `lynx:static`, `lynx:demo`, `lynx:bench`, cache and sitemap warming, the agent's planning) show a spinner or a progress bar. Commands run from code, a pipe, a scheduler log or with `--no-interaction` never ask and print plain lines, as before.

- A translatable text reads as `null` when no language in the visitor's fallback chain has a value, even if another language holds one, so `@if ($page->job_title)` and `$page->job_title ?: $default` work on pages translated only in part. Before, such a field read as an empty object, which PHP treats as true.

## 0.1.21

Released October 26, 2026. Nothing to run after updating; templates are scanned for texts again once.

- **Values in editable texts.** `@string` takes `replace:`, values for `:name` placeholders, so a text such as ":room is free until :time." is one text editors can reword and translate. The Texts tab lists each text's placeholders. See [Values in texts](/basics/views#values-in-texts).
- Templates that place a Livewire component (`<livewire:name>` or `@livewire('name')`) now declare the strings of its view, `livewire/name.blade.php`, so they show in the page's Texts tab. See [Texts in Livewire components](/basics/views#texts-in-livewire-components).
- `lynx:strings:scan` lists only templates that have a view. Templates without one (settings pages, menus, screens) declare no strings; they are counted below the table instead of listed as empty rows.
- **A new guide: [Build a Meeting Rooms App](/guides/meeting-rooms/).** Eight chapters build an application on Lynx: a law firm's meeting rooms, booked from the admin, a staff page, door and lobby screens and AI assistants, all through the same actions, with [Laravel Zap](https://www.laravel-zap.com/) for the calendars. The finished app is a starter you can clone, updated to each release: [LynxCMS/starter-meeting-rooms](https://github.com/LynxCMS/starter-meeting-rooms).

## 0.1.20

Released October 25, 2026. Run `php artisan lynx:install` after updating to get the page not found (see the [upgrade guide](/prologue/upgrade)).

- **The page not found is a page in the tree.** `lynx:install` creates `/not-found/`, a system page with a `not-found` template, which Lynx shows with status 404 and `noindex` for any front-end address that matches no page, in the visitor's language. Editors write it like any page. Superusers pick another page, or none, under **Settings > General** (`pages.set_not_found`). See [The page not found](/basics/views#the-page-not-found).
- **The site's name, logo and colors in the admin.** Superusers set them under **Settings > General**, with a preview; developers set defaults in `config/lynx-admin.php` (`LYNX_ADMIN_NAME`, `LYNX_ADMIN_LOGO`, `LYNX_ADMIN_BACKGROUND`, `LYNX_ADMIN_BRAND_ACCENT`). They show on the sign-in screens, in the sidebar and in the browser's tab titles. See [The site's name, logo and colors](/admin/#the-site-s-name-logo-and-colors).
- The admin's sidebar keeps its state, open or collapsed, between pages and visits, and no longer flashes open on each page.
- **French for visitors.** The forms and page password modules ship French strings next to English and Portuguese, so a `fr` language (or a regional locale such as `fr-CA`) shows them without a published copy.
- A form's default success and error messages (when it doesn't define `successMessage()` or `errorMessage()`) come from `lynx-forms::forms.sent` and `.failed`, in the visitor's language. They were English for everyone.

## 0.1.19

Released October 24, 2026.

- **PHPStan types fields through an extension.** `lynx:phpstan` (formerly `lynx:phpstan-stub`) writes your fields' types, and `vendor/lynxcms/core/phpstan/extension.neon` reads them, for pages and for repeater and matrix items. The stub it replaces failed PHPStan 2's stub checks, which can't see vendor classes, and left `$page->name` read only. See [Static analysis](/deeper/custom-field-types#static-analysis).
- `lynx:install` no longer asks to create a superuser when code runs it (`Artisan::call()` in a seeder or a test), where nobody can answer: it waited forever in tests, and elsewhere started `lynx:superuser` with no answers. It asks only when typed in a terminal.

## 0.1.18

Released October 24, 2026. Security hardening, and media from production for developers' machines. Run `php artisan lynx:migrate` after updating.

- **Media from production, on demand.** On a developer's machine, `LYNX_MEDIA_REMOTE` names production's media folder, and missing public files download from it when a page or an image size needs them. `lynx:export --without-files` makes a light package for this, and `lynx:media:pull` queues the downloads ahead. See [Working on a Live Site](/deeper/live-site#media-from-production).
- **The agent no longer holds the database while you read its plan.** Its changes are rolled back before the plan is shown, and approving replays them in a short transaction of their own. A run also has two minutes (`LYNX_AI_PLAN_SECONDS`); past that it stops and keeps nothing, so a slow model can't keep other writers waiting on SQLite.
- **Invitation links and password reset links are kept apart.** Invitation tokens have their own table, so a reset link, which lasts an hour, can't be used as a days-long invitation, and an invitation can't reset a password. Run `php artisan lynx:migrate`; links already sent keep working.
- **Form uploads take common document types by default.** A file question without its own types takes documents, images, spreadsheets, presentations and zip files, not any file a visitor sends. `extensions(['*'])`, or `*` in the form builder, takes any file as before.
- **Page passwords resist guessing from many addresses.** Besides five tries a minute per address, a protected page takes at most 100 wrong passwords an hour from all addresses together (`LYNX_PAGE_PASSWORD_MAX_FAILURES`), then refuses every try for the rest of the hour and logs a warning.
- **Page pickers keep to what editors may view.** The page table, the page picker and the link dialog no longer show or offer pages outside the editor's view scope, even from a crafted request. Pages a field already held still show, so a value an editor can't see doesn't look empty.
- **Exports leave out media of pages guests can't open.** A static export copies the files of pages that are published, out of the trash and open to guests, and no longer the whole media disk.
- **Sitemaps share only a plain guest's build.** A visitor your visibility rules show more to gets a sitemap built for them alone, never cached and sent with `no-store`, so their pages never reach the copy search engines read.
- **The page cache stores only what a plain guest sees.** A page rendered for a visitor a visibility rule treats apart (its `audience()` names a group, or the rule has none) is no longer stored, so a rule based on a header, an address or a cookie can't put its version in the copy every guest gets.

## 0.1.17

Released October 24, 2026. A security release: update soon.

- **Closed by default.** A user without a role has no rights. Before, every signed in user of the app could do everything until someone was given a role, including making themselves a superuser. `lynx:install` warns when nobody is a superuser, and `LYNX_OPEN_UNTIL_ROLES=true` keeps the old behavior on your own machine. See the [upgrade guide](/prologue/upgrade#from-0-1-16-to-0-1-17).
- **The installer creates your superuser.** `lynx:install` asks for the first superuser's name, email and password when nobody is one, so a new app needs no account made beforehand. `php artisan lynx:superuser` does the same at any time, or makes an existing account a superuser, and `--user` now takes an email too. See [Installation](/getting-started/installation#running-the-installer).
- **Visitors are not the system.** Actions run in a web request with nobody signed in act as a visitor, allowed only what is open to everyone. Code that writes for a visitor uses `lynx()->actingAs(Actor::system(), ...)`.
- **Exports from the admin are a guest's.** A static export started from the admin rendered pages as the signed-in editor, so pages for members and parts of templates for signed-in users ended up in the public copy. Each export now lists and renders pages as a visitor who is not signed in, and leaves the editor's session as it was.
- **Media fields never allow files that run.** A field's extensions can no longer include types a web server or a browser runs (`php`, `phar`, `html`, `svg`, `js` and the like), and fields that listed one stop accepting it. Private files that are not images, video, audio, PDFs or plain text download instead of opening, and every private file is sent with `nosniff` and a sandbox policy.
- **Form answers stay plain text.** In the CSV export, an answer that starts like a formula (`=`, `+`, `-`, `@`) gets a leading quote, so a spreadsheet shows it instead of running it. In the staff email, Markdown in answers is escaped, so a visitor can no longer add links or images to a mail your site sends.
- **The agent reads as the user it works for.** Its read tools (`find_pages`, `get_page`, module tools such as `list_submissions`) ran as whoever ran the code, which in a command or a queued job meant every right. They now run with the roles of the run's actor, like its writes.
- **URL downloads stay on the internet.** `media.store`, which the admin, MCP clients and the agent use, now downloads only from public web servers on the usual ports, checks every redirect, and stops at the field's size limit. Before, it fetched any address, including the server's own network. See [Storing files from code](/basics/images-and-files#storing-files-from-code).
- **Smaller fixes.**
  - Creating a page with the `system` status needs `system.manage`.
  - The invitation screen names the account only for a valid invitation, and is rate limited.
  - The MCP web route takes only Sanctum tokens with the `lynx:mcp` ability.
  - `inspect_seo` and the SEO preview check `pages.view` on the page itself.
  - `describe_schema` needs `pages.view` or `schema.manage`.
  - Read tools that name no permission need `pages.view`.
  - Page references show visitors only published pages that are out of the trash.
  - `media.store` never reads a file path from its input.
  - Moving a field's files on a privacy switch moves only files in the page's own folder.
  - Images that declare more than 50 million pixels are refused before they are decoded.
  - Content package archives with entries outside the package are refused before extraction.

## 0.1.16

Released October 24, 2026.

- **Private files.** A files or images field with **Private** on keeps its files off the public disk and serves them through `/lynx-media/{page}/{file}`, only to people who may open the page: staff who may view it, or visitors when it is published, its page gates let them through and the visibility rules allow it. Switching the setting moves existing files. See [Private files](/basics/images-and-files#private-files).

## 0.1.15

Released October 24, 2026.

- The training site starter runs its tests from a fresh clone: `php artisan test` no longer stops at a missing `tests/Unit` folder.

## 0.1.14

Released October 24, 2026.

- **A new guide: [Build a Training Company Site](/guides/training-site/).** Ten chapters build a bilingual site that brings in leads, takes paid bookings, serves members and runs surveys, from BlatUI's Bloom template. Its code runs in Lynx's test suite, and the finished site is a starter you can clone: [LynxCMS/starter-training](https://github.com/LynxCMS/starter-training).

## 0.1.13

Released October 24, 2026.

- **Survey results.** **Results**, next to each form in the admin, sums the answers up per question: counts per option, averages, date ranges and the latest written answers, with spam left out and a filter by the page a form was sent from. Agents read the same with the new `summarize_form` tool, and code with `FormResults`. See [Forms](/modules/forms#in-the-admin).

## 0.1.12

Released October 24, 2026.

- **Forms that members answer once each.** `Form::oncePerUser()`, or the form builder's **Members only, one answer each** setting, asks guests to sign in and refuses a second answer from the same account, in the visitor's language. See [Forms](/modules/forms#defining-a-form).

## 0.1.11

Released October 23, 2026.

- **JSON translations for regional languages.** A language with a regional locale such as `pt-PT` now reads `__('Book now')` from `lang/pt.json`, as it already read `lang/pt/*.php`. Laravel looks up JSON strings for the exact locale only, so these stayed in English before. `lang/pt-PT.json` still wins where it has a string.

## 0.1.10

Released October 23, 2026.

- **Submissions keep who sent them.** When a signed-in visitor sends a form, the submission records their account, shown in the inbox, the CSV export and the agents' `get_submission`. `Submission::query()->fromUser($id)` finds a member's answers. Run `php artisan lynx:migrate` for the new column.

## 0.1.9

Released October 23, 2026.

- **Structured data mappings from code and AI tools.** `seo.map_template` maps a template to a schema.org type, property by property, and `seo.unmap_template` removes it. Both are MCP and agent tools, and the admin's checks refuse a mapping that would make broken structured data. See [SEO, In code](/modules/seo#in-code).

## 0.1.8

Released October 23, 2026.

- **Family rules no longer block modules.** A home page that limits its children to some templates used to refuse the hidden branch a module installs there, such as menus under `/_menus/`. Pages created with the `system` status are now outside the site's family rules.

## 0.1.7

Released October 23, 2026.

- **List a choice field's options.** `lynx()->fields->choices('level')` gives every option of a choice field, in order, with labels in the current language, for filters, tabs and menus. See [`choice`](/basics/field-types#choice).

## 0.1.6

Released October 23, 2026.

- **Reserved field names say why they are refused.** Creating a field called `status`, `sort` or another name pages and selectors already use now says so, instead of "The selected name is invalid." The [list of reserved names](/basics/templates-and-fields#creating-fields) is in the docs.

## 0.1.5

Released October 23, 2026.

- **Sites whose app signs users in keep staff invitations.** When your app has its own `config/fortify.php`, as a site with sign-ups does, everyone signs in through your app's screens. Lynx now keeps inviting staff and keeps the Account security screen in that case. `LYNX_ADMIN_AUTH=app` chooses it explicitly. See [Who signs users in](/admin/sign-in#who-signs-users-in).

## 0.1.4

Released October 23, 2026.

- **People who sign up get a `guest` role.** Install creates a `guest` role with no grants, and Lynx gives it to each new user when Laravel's `Registered` event fires. A sign-up sees the website and never the admin, even on a site where nobody held a role yet, which used to give every signed in user full rights. `LYNX_REGISTRATION_ROLE` picks another role, or none. See [People who sign up](/admin/permissions#people-who-sign-up).

## 0.1.3

Released October 23, 2026.

- **Restoring a backup into a new database works.** `lynx:import --with-schema` used to fail on sites with a role limited to a branch of the page tree, because it applied roles before the pages they point at existed. It now imports languages, fields and templates, then the pages, then the roles. The whole import runs in one transaction, dry runs included: if any step fails, it lists every error and writes nothing.
- The `content.import` action takes `with_schema`, so code can do the same import as the command.

## 0.1.2

Released October 23, 2026.

- **Cache tab in the page editor.** Every page with a URL shows whether guests get a cached copy, and why not when they don't. Users with `page_cache.manage` also get the template's cache rule and a button to clear the page.
- **Modules can add page editor tabs** with `EditorTabs`.
- **Templates in use can't be deleted.** The template screen lists the pages that use the template, each linking to where its template is switched. The `templates.delete` refusal names those pages, so scripts and agents know what to do.
- **One-language sites see no language wording.** The admin hides the Translatable checkbox, "(default language only)" notes and similar text until a second language exists. Text, textarea and URL fields are created translatable, so adding a language later just works. `lynx()->languages->isMultilingual()` gives modules the same check.
- **Options fields explained.** The field form describes how `options` differs from `choice`, and the forms module hides `options` from the type menu with the new `FieldTypeChoices`.
- The admin's CSS and JavaScript are built when packages are split instead of being committed, so `lynxcms/admin` still ships them and needs no build step.

## 0.1.1

Released October 23, 2026.

- **Module screens work with cached routes.** After `php artisan route:cache`, the page cache, page password and sitemap screens answered 500. Modules now register screens with `Admin::screen()`, which the route cache keeps.
- **Pending module migrations are announced.** After `composer require` of a module with migrations, Composer prints which package has database changes waiting. The new `php artisan lynx:migrate` lists them, asks whether the database is backed up, and runs only Lynx's migrations.

## 0.1.0

Released October 22, 2026. The first public release: core, admin, MCP server, AI agent and the menus, media, forms, SEO, sitemap, page cache, page password and static site modules, on Packagist.
