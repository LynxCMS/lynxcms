# Plan: a media library

Status: agreed on 2026-12-10 in a lean form. ADR-0160 to ADR-0163, with ADR-0165 amending ADR-0161: values find their row by path and gain no `media` key, and a page upload gets its row when a save keeps it. ADR-0166 keeps documents out: the library holds images, video and audio. Roadmap item "A central media library, shared by pages, next to the per page files". EmDash's media library was the reference for the screens.

## Goals

- Every file uploaded on a site is in the library: uploaded on the library screen or in a page's field.
- An editor can upload to the library and choose the file on pages, or choose a file another page uploaded.
- Images have alt text, a description for longer text, and the fields a media field adds (caption, copyright, photographer).
- Deleting a file a page uses takes a deliberate step.
- Existing sites get every file in the library without a file moving or a URL changing.
- Left out until a site needs it: cropping, replacing a file's bytes, duplicate detection, folder permissions, a trash for files, a set of fields for the whole site.

## Fields for files (ADR-0160)

Built first, on the images and files pages already have.

- **Alt text** on images, translatable. **Description** stays, for longer text a template shows. `Pageimage::alt()` returns the alt text, else the description, so images saved before alt text existed keep theirs and no data moves.
- **Decorative**, a switch on each image: `alt()` returns an empty string, so screen readers skip the image, and a check for missing alt text can tell it from one nobody wrote.
- **Fields of each file.** `images` and `files` take a `fields` setting, as repeaters do (ADR-0044): existing fields every file of the media field has, such as Caption, Copyright or Photographer (a page field). Values sit in the file's item like a repeater item's subfields, translatable ones per language. Templates read `$image->copyright`. `<x-lynx-image figure>` prints `caption` and `copyright` in a `<figcaption>` when the field has them.
- No fields are made on install, since names such as `caption` collide with the guides' and starters' fields. The docs show how to add them.

## The library (ADR-0161)

- **`lynx_media`**, one row per file: disk, path, name, type, bytes, dimensions, `folder_id`, `home_page_id` (the uploading page, or null for a library file), who uploaded it and when. Library files also keep their tags, focus point and decorative switch on the row.
- **`lynx_media_texts`**, `(media_id, language_id, alt, description)`, for library files.
- **`lynx_media_folders`**, nested folders.
- **`lynx_media_usages`**, `(media_id, page_id, field_id, language_id, item_key)`, for live and trashed pages, kept in step by the value writer in the save's transaction, like the page reference index (ADR-0145). Used by **Used in** and **Unused**.
- **Uploads.** `media.store` adds a row for every upload. Page files stay at `{root}/{page id}/`; library files go to `{root}/library/{media id}/`. Files of private fields (ADR-0077) get no row and stay out of the library.
- **Existing files.** `lynx:media:backfill` adds rows for files already stored, from the field tables, drafts and trashed pages, in chunks. The migration only creates the tables.
- **Values** gain `media`, the row's id, and keep their own copy of the file's path, type, size and dimensions, so rendering a page reads no extra table.
- **Deleting.** A file with a row is deleted only by `media.delete`. Removing it from a page, or deleting the page, keeps it; a file no page uses shows under **Unused**. `media.prune` keeps deleting files without a row (sizes of deleted files, failed uploads).

## Details (ADR-0162)

- A library file's details (alt text, description, tags, focus point, decorative) live on its row and are edited in the library.
- A page file's details live in the uploading page's value, as today. The library shows them read only, with **Edit on page** (the field address of ADR-0145).
- **Choosing a page file on another page makes it a library file**: its details are copied to the row once, in the same action, and `home_page_id` becomes null. So only library files are shared, and there is one place to fall back to.
- A page that uses a library file reads each detail from its own value first, then from the library, per language along the chain. The fields a media field adds (ADR-0160) are always the page's own.

## Visibility and deleting (ADR-0163)

- **Who sees a file.** Library files: anyone with `media.view`. Page files: whoever may view (`pages.view`) the uploading page. Superusers see everything.
- **Choosing a file is checked.** `pages.save` refuses a value that adds a `media` id the actor can't see, as it refuses page references outside their view (ADR-0154).
- **Used in** lists the pages the user may view and counts the others without naming them.
- **Deleting a used file** shows the pages that use it and enables **Delete** only after the editor types `DELETE` (the same word in every language). `media.delete` refuses a used file without `confirm_used: true`, which the admin sends after the word matched, checked again on the server; agents get the refusal with the pages and ask their user. It refuses a file used on a page the user can't view. An unused file asks for a plain confirmation.
- **Unused media insight.** A media source for `lynxcms/insights` reports files no live, draft or trashed page has used for 30 days, with their count and size. Insights may not plan deletions (ADR-0155), so it only informs and its text points to the library's **Unused** filter.

## Admin

- **Media** in the sidebar: a grid and a list, search (file names; alt text, descriptions and tags of library files), a type filter (images, video, audio, documents), **Unused**, folders, upload with drag and drop.
- **Zoom** on grid tiles, list rows, the details dialog and the picker, sharing the media field's zoom.
- **Details dialog:** preview, file name, size, dimensions, type, upload date, URL; alt text, description, tags, focus point, decorative and folder for library files, else **Edit on page**; **Used in**; **Delete**.
- **Choose from library** beside each upload zone of a media field, in each language's tab with `per_language`. A chosen file takes the tab's language.

## Page Finder

The Finder compares media fields only by how many files they hold. It gains their item properties (ADR-0049): alt text, description, tags, file name, type, width, height, language with `per_language`, and the fields a media field adds, each with its type's operators. Properties compare a page's own values. Fields a role may not view stay out (ADR-0151).

## Performance

- Rendering: unchanged, since values carry their file's facts.
- A save: a diff of the page's rows in `lynx_media_usages`.
- The library screen: 60 files a page, indexed on `(folder_id, created_at)` and `mime`; page files filtered by `PageScope` on their uploading page, skipped for superusers. Measured with 100,000 files (20% page files on 50 pages, 44,000 usages) on 2026-12-10: the count and a page of 60 each take under 10 ms on SQLite and under 30 ms on PostgreSQL for a folder, a type, Unused and the last page; a search takes 30 to 50 ms and 70 to 80 ms (LIKE, no index); Missing alt text took 440 ms and 200 ms with usages indexed on `media_id` alone, so the table indexes `(media_id, page_id)` instead: 16 ms and 40 ms. A user with a scoped role adds a few milliseconds.
- Thumbnails: the `thumb` size is made at upload, and `lynx:media:backfill` queues them for existing files, so opening the library doesn't make 60 sizes at once.

## Pull requests, in order

1. Fields for files: alt text, decorative, `fields` on media fields, the inputs in the file details, values on `Pagefile`, `<x-lynx-image figure>`.
2. The library's data: tables, rows on upload, `lynx:media:backfill`, usages, `media.delete` with `confirm_used`, folders, prune skipping files with a row.
3. The library screen: grid, list, search, filters (Unused, Missing alt text), folders, upload, zoom, the details dialog with the focus point, Used in and the typed confirmation, thumbnails made at upload and queued by the backfill.
4. **Choose from library** in media fields, making a page file a library file when chosen, the details fallback, and the `media` id check on save (choosing is the first way a value gets a file from outside its page).
5. Page Finder properties of media fields, and the Unused media insight.

Each PR updates the docs it touches.

## Later

- Cropping, rotating and flipping.
- Replacing a file's bytes behind every page that uses it.
- Duplicate detection by hash.
- A set of fields for every file on the site, and fields on library files.
- Selectors and the Finder reading a library file's details through the pages that use it.
- Folder permissions, a trash for files.
- Images without alt text and duplicate files as insights.
