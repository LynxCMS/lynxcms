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
- **`lynx_media_texts`:** `(media_id, language_id, description)`, the description per language of files whose home is the library. Languages are rows (rule 4).
- **`lynx_media_folders`:** `id`, `parent_id`, `name`, `sort`. One table for nested folders.
- **`lynx_media_usages`:** `(media_id, page_id, field_id, language_id, item_key)`, kept in step by the value writer in the same transaction, like `lynx_page_references` (ADR-0145). Drafts are not indexed. `lynx:media:usages:rebuild` repairs it.
- **Values** keep their keys and gain `media`, the row's id. The file's path, type, size and dimensions are read from the row, so replacing a file reaches every value. Values keep their own `focus`, `description`, `tags` and `language`.
- **Files stay where they are.** Uploads in a page still go to `{root}/{page id}/`; library uploads go to `{root}/library/{media id}/`.
- **Backfill:** a migration adds a row for every stored file, from values, item tables and revisions, with the page as its home, and writes `media` into the values. `lynx:media:backfill` runs it again for files that were missing on disk during the migration (ADR-0082).

## Details: where they live and which one wins

A file's details are its description per language, its tags and its focus point.

| Uploaded in | Home of its details | Library dialog |
|---|---|---|
| The library | The library row | Edits them |
| A page's field | That page's value | Shows them, with **Edit on page**: the field address of ADR-0145, at the field, item and language |

A page reads a file's details in this order: its own value, then the home. A description falls back along the language's chain at each step. Nothing is copied: the order is applied when the page is read (rule 5). The library never writes a page's values, so drafts, locks, permissions and revisions keep applying.

**A home that goes away.** When the uploading page removes the file, or the page is deleted for good, the row becomes the home: the page's details are copied to the row once, in the same action, and `home_page_id` becomes null. Other pages that use the file keep the same details.

## Visibility

| File | Who sees it in the library and the picker |
|---|---|
| Home is the library | Anyone with `media.view`. |
| Uploaded on a page, public | Anyone who may view the home page or a page that uses the file. |
| Private field (ADR-0077) | Only who may view its page. Never offered in the picker of another page, never moved to the library. |

- **Add to library** makes the row the home of a public page file (`media.adopt`), so everyone with `media.view` sees it.
- `lynx-media.library.shared_page_files` (default false) shows every public page file to anyone with `media.view`.
- **Used in** lists the pages the user may view and counts the others ("Used on 3 more pages you can't open"), without naming them.

## Deleting

- Removing a file from a page keeps the file. It stays in the library and shows under **Unused** when no page uses it.
- Deleting a page keeps its files, which move to the library as above.
- `media.delete` (permission `media.delete`) deletes a file and its sizes. It is refused while the file is used on a page the user can't view, and asks for confirmation while it is used on pages they can. Drafts and revisions that hold the file are counted in the confirmation, and show the file as missing after it is gone.
- `media.prune` keeps deleting what has no row: sizes no longer used and files left by a failed upload. Files with a row are only deleted by `media.delete`.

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
- **Details dialog:** the preview, file name, size, dimensions, type, upload date and URL; the description per language, tags, folder and focus point when the library is the home, else **Edit on page**; **Used in**; **Replace** and **Delete**.
- **Fields:** each upload zone, in each language's tab with `per_language`, gets **Choose from library**. A chosen file takes the tab's language, as an upload there does. The picker has the library's search, filters and folders, and offers only files the field accepts (its extensions and limits).

## Pull requests, in order

1. Tables, rows for new uploads, the backfill, the usage index, and values read through the row. No screens.
2. The library screen and the details dialog, read only for page files.
3. **Choose from library** in the fields.
4. Library uploads, `media.update`, folders, `media.adopt`, `media.replace`, `media.delete`, Unused, and homes moving to the library.
5. Docs: a Media library section in Images and Files, the actions, the setting.

## ADRs to write

- The library's tables and values pointing to rows (supersedes the part of ADR-0046 that deletes unused files with a row).
- Details: the home and the order a page reads them in.
- Visibility of page files in the library.

## Later

- Cropping, rotating and flipping.
- Folder permissions.
- A file per language on a library item.
- A trash for files.
