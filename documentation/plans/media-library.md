# Plan: a media library

Status: agreed on 2026-12-10, nothing built. Roadmap item "A central media library, shared by pages, next to the per page files". Builds on ADR-0046 (media lives with its page), ADR-0077 (private media), ADR-0145 (field addresses) and ADR-0150 (a file per language). EmDash's media library was the reference for the screens.

## Goals

- Every file is in the library, whether it was uploaded on the library screen or in a page's field.
- An editor can upload to the library and then choose the file in a page, or upload in a page and find the file in the library.
- Fields work as they do now: a tab per language with `per_language`, the focus point, the description per language, tags.
- Existing sites get a library of every file they have, without moving a file or changing a URL.
- Cropping is left out. The focus point is the only image setting.

## Data

- **`lynx_media`:** one row per file: `id`, `disk`, `path`, `name`, `mime`, `bytes`, `width`, `height`, `folder_id` (null is the main library), `home_page_id` (null when the library is its home), `private`, `uploaded_by`, `created_at`, `updated_at`.
- **`lynx_media_texts`:** `(media_id, language_id, description)`, the description per language from the file's home. For a library file it is the source. For a page file it is derived data kept in step by the value writer when the home page saves, like the search index (ADR-0054), so the library and selectors read every file's description in one place. Languages are rows (rule 4).
- **`lynx_media_folders`:** `id`, `parent_id`, `name`, `sort`. One table for nested folders.
- **`lynx_media_usages`:** `(media_id, page_id, field_id, language_id, item_key)`, kept in step by the value writer in the same transaction, like `lynx_page_references` (ADR-0145). Drafts are not indexed. `lynx:media:usages:rebuild` repairs it.
- **Values** keep their keys and gain `media`, the row's id. They keep their copy of the path, type, size and dimensions, so rendering a page reads no extra table (see Performance). Every save takes those facts from the row, and `media.replace` updates them in live values. Values keep their own `focus`, `description`, `tags` and `language`.
- **Rows** also hold `hash` (SHA-256 of the bytes), `sizes_bytes` (the bytes of its sizes, updated when a size is written or deleted) and `version` (raised by `media.replace`, added to URLs as `?v=` so caches fetch the new file).
- **Files stay where they are.** Uploads in a page still go to `{root}/{page id}/`; library uploads go to `{root}/library/{media id}/`.
- **Backfill:** the migration only creates the tables. `lynx:media:backfill` adds a row for every stored file (from item tables, drafts, trashed pages and revisions, the scan `media.prune` already runs daily), with the page as its home, in chunks, and writes `media` into the values. It runs again safely, and also for files that were missing on disk (ADR-0082). Values without `media` keep working: they are matched to rows by `(disk, path)`, unique.

## Details: where they live and which one wins

A file's details are its description per language, its tags and its focus point.

| Uploaded in | Home of its details | Library dialog |
|---|---|---|
| The library | The library row | Edits them |
| A page's field | That page's value | Shows them, with **Edit on page**: the field address of ADR-0145, at the field, item and language |

A page reads a file's details in this order: its own value, then the home. A description falls back along the language's chain at each step. Nothing is copied: the order is applied when the page is read (rule 5). The library never writes a page's values, so drafts, locks, permissions and revisions keep applying.

**A home that goes away.** When the uploading page removes the file, or the page is deleted for good, the row becomes the home: the page's details are copied to the row once, in the same action, and `home_page_id` becomes null. Other pages that use the file keep the same details.

## Fields for files

Sites need more than a description on a file: a caption, a copyright line, the photographer. ProcessWire lets a site add fields to its images; Lynx does it the way repeaters already list their subfields (ADR-0044).

- **The media field set.** Setup › Media lists the fields every file may have, beyond the built-in description and tags. They are ordinary fields made in the Fields screen, so any type that can be a repeater subfield works: text (copyright), textarea (caption), a page field (an author who is a page on a `person` template), a choice (license), a date. Each field's `translatable` setting decides whether it has a value per language, read with fallback, as subfields do. New installs get **Caption** (textarea, translatable) and **Copyright** (text).
- **Who edits it.** The set is schema: changing it is an action (`media.fields.save`) that needs `fields.manage`, so a role other than superuser can be given it. It travels with `lynx:schema:export` and drafts like other schema.
- **Alt text is built in on images.** Today an image's description is its alt text: `<x-lynx-image>` prints it in `alt`. Images label it **Alt text** in the page editor and the library, and `Pageimage::alt()` returns it (`description()` stays, as the same value). Files keep the label **Description**, used as link text. No data moves: the stored key stays `description`. A **Decorative** switch per image prints `alt=""`, so screen readers skip it, and the insight leaves it out. Alt text follows the same rule as the rest: the page's own, then the home's, so a page can describe a library photo for its own context.
- **Each media field picks.** An `images` or `files` field has an `item_fields` setting, the set's fields it shows (default all), so a logo field can leave out Copyright while a gallery shows Photographer.
- **Storage.** A file's values for these fields sit in its item's data, as a repeater item's subfields do: shared values in the row with language 0, translatable ones in each language's row. A library file stores its own in `lynx_media_items`, which has the shape of an item table keyed by `media_id`. No table per field.
- **Which value wins.** The same rule as the description: the page's own value, then the home's, per field and per language along the chain.
- **Field access (ADR-0151)** applies to these fields in the page editor, the library dialog, the Finder and agents.
- **Templates read them** on the file: `$image->copyright`, `$image->get('author')` (a page for a page field), and `<x-lynx-image>` gains an optional `figure` that prints the caption and the copyright in a `<figcaption>`.
- **Searching.** Text values of these fields are searched in the library, compared by selectors (`gallery.copyright%=Reuters`, with the home fallback) and offered in the Page Finder with their type's operators.
- **Insight.** "Images without copyright" can join the media source when a site marks a field of the set as expected (`required_for_insights`); left for later.

## Searching

- **The library** searches file names, descriptions in the editor's language (along its fallback chain) and tags.
- **Selectors** read a file's description as a page shows it. `gallery.description%=harbor` matches the value's own description, or, when it has none in that language, the home's, from `lynx_media_texts`. `ItemPropertyCompiler` (ADR-0049) gains the fallback for values with a `media` id; values without one compare as today. Tags work the same way. Selectors also gain `gallery.media=42`, the pages that use a file, which **Used in** shows too.
- **Page Finder** compares item fields only by how many items they hold today. For fields whose type names item properties (`HasItemProperties`), it offers the properties: for images and files, description (contains), tags (is), file name (contains), type (images, video, audio, documents), width and height (numbers), and language with `per_language`. Repeater and matrix subfields are not part of this plan.
- Fields a role may not view stay out of the Finder (ADR-0151), and their properties with them.

## Permissions

### Visibility

| File | Who sees it in the library and the picker |
|---|---|
| Home is the library | Anyone with `media.view`. |
| Uploaded on a page, public | Anyone who may view the home page or a page that uses the file. |
| Private field (ADR-0077) | Only who may view its page. Never offered in the picker of another page, never moved to the library. |

- **Add to library** makes the row the home of a public page file (`media.adopt`), so everyone with `media.view` sees it.
- `lynx-media.library.shared_page_files` (default false) shows every public page file to anyone with `media.view`.
- **Used in** lists the pages the user may view and counts the others ("Used on 3 more pages you can't open"), without naming them.
- **Field access (ADR-0151).** A use in a field the user's roles may not view doesn't count toward seeing the file. Fields with managed access are few, so the actor's hidden field ids are read once per request and left out of the usage query.
- **Trashed pages** count as uses. **Used in** marks them, so a file isn't deleted while a restore could still need it, and they keep it out of **Unused**.
- **Query.** Visibility is one `EXISTS` on `lynx_media_usages` joined to pages, filtered by `PageScope` for `pages.view` (the closure table makes branches cheap). Superusers, the console and roles with an unlimited `pages.view` skip it.

### Writes

- **Choosing a file is checked like a page reference (ADR-0154).** `pages.save` refuses a value that adds a `media` id the actor can't see in the library, so an editor can't put an id in the form and show a hidden or private file on their page. Files the value already holds are kept.
- **Private files** (ADR-0077) are never offered by the picker, refused by `pages.save` on another page, and refused by `media.adopt`. The library holds public files only at first.
- **Library details.** `media.manage` changes the description of a library file, which shows on every page without a description of its own, pages outside the editor's scope included. That is the point of a shared library; folder permissions come later if a site needs them.
- **Agents and MCP** get the same actions and checks, as their user or the anonymous role. `media.store` keeps its rules for URLs (public hosts only).
- **URLs.** Library files sit at `{root}/library/{media id}/`, public as page files are today: anyone with the address can open them. The library is for files meant for the site.

### Permissions to add

`media.view`, `media.upload`, `media.manage`, `media.delete`. The installer gives them to the editor role, except `media.delete`.

## Deleting

- Removing a file from a page keeps the file. It stays in the library and shows under **Unused** when no page uses it.
- Deleting a page keeps its files, which move to the library as above.
- `media.delete` (permission `media.delete`) deletes a file and its sizes. It is refused while the file is used on a page the user can't view. Drafts and revisions that hold the file are counted in the confirmation, and show the file as missing after it is gone.
- **Deleting a file a page uses needs a typed confirmation.** The dialog warns that the file is used, lists the pages (as **Used in** does) and how many drafts and revisions hold it, and enables **Delete** only once the editor types `DELETE` in its field. The word is `DELETE` in every language; the sentence around it comes from the language files. An unused file asks for a plain confirmation.
- **The action checks it too**, so MCP clients and the agent can't skip it: `media.delete` refuses a used file unless its input has `confirm_used: true`. The admin sends it only after the typed word matched, checked again on the server in the Livewire component. Agents get the refusal with the pages that use the file, and must ask their user.
- Deleting several files from **Unused** needs no typed word, since none is used; if one became used since the list loaded, the action refuses it and the rest are deleted.
- `media.prune` keeps deleting what has no row: sizes no longer used and files left by a failed upload. Files with a row are only deleted by `media.delete`.

## Performance

| Path | Cost |
|---|---|
| A page render | No change: values carry their file facts, as today. |
| A save | A diff of the page's rows in `lynx_media_usages`, in the save's transaction, like the reference index. The facts of chosen files come from their rows in one query. |
| The library screen | 60 files a page, ordered by `created_at` (indexed with `folder_id`), filters on `mime` and `folder_id`, search on `name` and the descriptions in the editor's language. One `EXISTS` for visibility, skipped for superusers. Target: under 100 ms with 100,000 files and 50,000 pages on SQLite and PostgreSQL, measured with `lynx:bench` before PR 2 merges. |
| Thumbnails | The `thumb` size is made when a file is stored (queued with `queue_sizes`), so opening the library never makes 60 sizes at once. `lynx:media:backfill` queues thumbs of existing files. |
| Backfill | The same scan as `media.prune`, chunked, as a command, outside the migration. |
| `media.replace` | Rows of live values from `lynx_media_usages`; a `ContentChanged` for those pages, so the page cache and menus clear. |
| `media.prune` | Today it lists every file on the disk daily, which is slow and billed per request on S3 or R2 with many files. With rows it lists only the folders of rows changed since the last run, plus the upload folder for failed uploads. |

## Disk usage

- **Reuse.** Today a logo used on 30 pages is 30 copies, each with its sizes. Choosing from the library keeps one.
- **Duplicates on upload.** `media.store` computes `hash`. An upload equal to a file the user can see offers that file instead; the editor may still upload a copy.
- **Growth.** Files removed from pages are no longer pruned, so the library grows until someone deletes. **Unused** and the insight below keep that visible.
- **Sizes.** Each original has its sizes: presets, srcset widths, and a new set after every focus change (the focus is in the size's name), which stays until the file goes. With rows, changing the focus deletes the sizes made for the old focus, and `sizes_bytes` counts what is left.
- **Limits.** Library uploads use `lynx-media.library.max_kb` and `max_width`/`max_height` (2560), scaled down as fields do.
- **Report.** The library's header shows the total: originals, sizes, and unused files. Backups with `--files` copy all of it, unused files included.

## Insights

A media source for `lynxcms/insights`, registered by the media module when insights is installed. ADR-0155 refuses plans that delete, which is right for files (a plan approved weeks later, files used only in revisions), so these insights inform and point to the library.

| Insight | Finds | Evidence | Weight |
|---|---|---|---|
| Unused media | Files no live, draft or trashed page uses, uploaded more than `lynx-media.library.unused_after_days` (30) ago | Count, bytes with sizes, oldest upload, how many only revisions hold | Bytes |
| Duplicate files | Rows sharing a `hash` | Groups, bytes that one copy each would save | Bytes |
| Images without alt text | Images on published pages with no alt text in a published language, from the page or its home, and not marked decorative | Pages, languages | Views of the pages when metrics exist (ADR-0156), else the count |
| Large originals | Originals over 5 MB used on published pages | Files, pages | Bytes |

- The first three are worth building first; large originals can wait.
- **A link to the library.** An insight lists pages, but these are about files. `Insight` gains an optional `url` (a new argument with a default, so existing sources keep working), and the report shows it as a button: **Open in Media library**, with the filter applied.
- Deleting stays an editor's choice in the library: select files under Unused, **Delete**, confirm.

## Actions and permissions

Every write is an action (rule 1), so MCP and the agent get them too.

| Action | Does | Permission |
|---|---|---|
| `media.store` | Uploads to the library (with a folder) or to a page's field, as now, and adds the row | `media.upload` |
| `media.update` | Description, tags, focus and folder of a file whose home is the library | `media.manage` |
| `media.replace` | New bytes behind a row: same id, same path when the extension matches. Clears the focus point. Lists the pages and languages that use the file | `media.manage` |
| `media.adopt` | Makes the library the home of a page file | `media.manage` |
| `media.delete` | As above | `media.delete` |
| `media.folders.save`, `media.folders.delete` | Folders. Deleting a folder moves its files to its parent | `media.manage` |

## Admin

- **Media** in the sidebar: a grid and a list, search by file name and description in the editor's language, a type filter (images, video, audio, documents), the Unused filter, folders, upload with drag and drop, moving files onto a folder.
- **Zoom.** Grid tiles, list rows, the details dialog and the picker have the zoom button of the media field, which opens the image at full size in a dialog. The field's partial is shared, not copied.
- **Details dialog:** the preview, file name, size, dimensions, type, upload date and URL; the description per language, tags, the media field set's fields, folder and focus point when the library is the home, else **Edit on page**; **Used in**; **Replace** and **Delete**.
- **Fields:** each upload zone, in each language's tab with `per_language`, gets **Choose from library**. A chosen file takes the tab's language, as an upload there does. The picker has the library's search, filters and folders, and offers only files the field accepts (its extensions and limits).

## Pull requests, in order

1. Tables, rows for new uploads (hash, thumb), the backfill command, the usage index, the `pages.save` check on `media` ids, and values normalized from rows. No screens.
2. The library screen and the details dialog, read only for page files, with zoom and search.
3. The media field set: Setup › Media, `media.fields.save`, `item_fields`, the values in the page editor's file details and on `Pagefile`.
4. **Choose from library** in the fields, and the home fallback in selectors.
5. Library uploads, `media.update`, folders, `media.adopt`, `media.replace`, `media.delete`, Unused, and homes moving to the library.
6. Page Finder conditions on image and file properties.
7. The insights source (unused, duplicates, missing alt text) and `Insight::$url`.
8. Docs: a Media library section in Images and Files, the actions, the settings, the insights.

## ADRs to write

- The media field set: fields on files, chosen per media field, with the home fallback.
- The library's tables and values pointing to rows (supersedes the part of ADR-0046 that deletes unused files with a row).
- Details: the home and the order a page reads them in.
- Visibility of page files in the library, and the `media` id check on save.
- An amendment to ADR-0155 for `Insight::$url`.

## Later

- Cropping, rotating and flipping.
- Folder permissions.
- A file per language on a library item.
- A trash for files.
