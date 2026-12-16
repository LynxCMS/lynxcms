---
title: Images and Files
description: Image, file and video fields, uploads, responsive sizes made on demand, focus points, alt text, video posters and captions, fields of each file, tags and downloads per language.
---

# Images and Files

The `lynxcms/media` package adds three field types: `images`, for photos and illustrations, `files`, for documents such as PDFs, and `videos`. Files belong to the page that holds them, each with a description per language and tags. Images also have alt text, a focus point, and Lynx makes the sizes your templates ask for on demand, cropped around that point.

## Installation

```bash
composer require lynxcms/media
php artisan storage:link
```

`storage:link` makes the `public` disk reachable from the web, as in any Laravel app. Files are stored in `storage/app/public/lynx/{page id}/`; set `LYNX_MEDIA_DISK` to use another disk.

## Adding fields

Create the fields once, in `php artisan tinker` or a seeder (a Laravel class that fills the database, run with `php artisan db:seed`):

```php
lynx()->fields->create('gallery', 'images', settings: ['max_files' => 12, 'tags' => ['hero', 'detail']]);
lynx()->fields->create('cover', 'images', settings: ['max_files' => 1, 'min_width' => 800]);
lynx()->fields->create('downloads', 'files', settings: ['extensions' => 'pdf zip']);
```

| Setting | Meaning |
| --- | --- |
| `max_files` | Most files. `1` makes templates read one file instead of a list. |
| `extensions` | Allowed extensions, separated by spaces. Types a web server or a browser runs (`php`, `phtml`, `phar`, `html`, `svg`, `js`, `xml` and the like) are never allowed, since media files are served from your site's address. |
| `max_kb` | Largest upload, in kilobytes. |
| `min_width`, `min_height` | Smaller images are refused. |
| `max_width`, `max_height` | Larger images are scaled down on upload. Default 2560. |
| `tags` | Tags editors may choose; empty allows any tag. |
| `private` | Keep the files private: see [Private files](#private-files). |
| `fields` | Fields each file has, such as a caption or a copyright: see [Fields of each file](#fields-of-each-file). |

[Field Types](/basics/field-types#media) lists the defaults.

## Uploading in the admin

Editors drop files on the field, then drag them into order (or use the arrow buttons under each file). Each file can be hidden, described in each language and tagged, and each image gets alt text in each language and a focus point with a click.

A photo larger than the field's `max_width` and `max_height` is scaled down in the browser before it uploads, so a 20 MB photo from a phone arrives as a file of a few hundred kilobytes and fits the upload limit. JPEG, PNG and WebP files are scaled; animated images and other types are sent as they are. The server checks every file and scales it again if needed, as files stored through `media.store`, MCP clients or the agent don't pass through the browser.

Files are stored with their page, so a page must exist before it can hold them. A required images or files field doesn't block creating a page: the New page screen leaves it out and creates the page unpublished. Editors add the files in the page editor, then publish it.

## Showing images

The `<x-lynx-image>` component prints an `<img>` tag with the size you ask for, its `width` and `height`, a `srcset` for sharp images on every screen, and lazy loading. Use it in the template's view, such as `resources/views/templates/post.blade.php`:

```blade
<x-lynx-image :image="$page->cover" :width="1200" sizes="100vw" />

@foreach ($page->gallery as $image)
    <x-lynx-image :image="$image" :width="400" :height="300" />
@endforeach
```

With a width and a height, the image is cropped to exactly that size around its focus point. With only a width, it keeps its proportions. Pass `:lazy="false"` for an image at the top of the page.

The `alt` attribute holds the image's alt text in the current language. An image saved without alt text uses its description instead, and you can pass `alt` to the component yourself. The description is for longer text, such as a caption under the image.

An image that only decorates the page, such as a background pattern, has nothing for a screen reader to read. Editors switch on **Decorative** in its details, and the component prints `alt=""`, so screen readers skip it.

For other markup, an image gives you its sizes directly:

| Method | Gives |
| --- | --- |
| `url()`, `width()`, `height()` | The original. |
| `size(800, 600)` | Exactly that size, cropped around the focus point. |
| `resize(400)` | 400 pixels wide, keeping the proportions, never larger than the original. |
| `webp()` | A WebP copy. |
| `preset('card')` | A named size from `config/lynx-media.php` (`thumb`, `card` and `hero` by default). |
| `srcset([400, 800])` | A `srcset` value. |
| `alt()`, `isDecorative()` | Its alt text in the current language with fallback, or `''` for a decorative image. |
| `description()`, `tags()`, `hasTag('hero')` | Its description and tags, in the current language with fallback. |

```blade
<div style="background-image: url('{{ $page->cover->size(1920, 600)->webp()->url() }}')"></div>
```

Sizes are made the first time their file or URL is asked for, always from the original, and kept next to it. Calls chain into one file: `$image->size(300, 300, 75)->webp()` is a single WebP file, `photo.300x300-q75.webp`.

### Sizes in a queue

A page that shows many new sizes at once, such as a gallery right after an upload, makes all of them while it renders, so its first visitor waits. With a [queue worker](https://laravel.com/docs/queues#running-the-queue-worker) running, you can have a queue make them instead. Set it in `.env`:

```ini
LYNX_MEDIA_QUEUE_SIZES=true
```

A size that doesn't exist yet is then made by a queued job, and the page shows the nearest image that exists in the meantime: the smallest larger size of the same picture, or the original. `<x-lynx-image>` with both a width and a height crops that image in the browser at the focus point, so it looks the same, only heavier to load. If you print `$image->size(...)->url()` into an `<img>` of your own, give it `object-fit: cover` for the same result. The page cache doesn't store a page while it shows such an image, and stores it once the sizes are made.

Code that reads a size's file, through `$image->size(...)->file()`, still gets it made at once, and a static site build makes every size while it renders. The setting is off by default. `php artisan lynx:doctor` warns when it is on and the queue connection is `sync`, as each size would then be made during the render all the same.

## Tags

Tags group the files of a field. `tagged()` keeps the files with a tag, here in a template's view:

```blade
@foreach ($page->gallery->tagged('hero') as $image)
    <x-lynx-image :image="$image" :width="1600" />
@endforeach
```

## A file per language

You can give a page a different image or document in each language, such as a banner with text in it, or a brochure per language. Turn on **A file per language** in the field's settings, or `per_language` in code, once in `php artisan tinker` or a seeder:

```php
lynx()->fields->create('hero', 'images', settings: ['max_files' => 1, 'per_language' => true]);
```

The field then shows a tab per language in the page editor. Each tab has two groups, each with its own upload zone: the language's own files, and the files **Shared by every language**, which every tab shows. A file's details have a **Language** select to move it to another language or to the shared files. A tab without files of its own says what visitors see instead.

Templates read the field as before, and get the current language's files. In a template's view, such as `resources/views/templates/home.blade.php`:

```blade
<x-lynx-image :image="$page->hero" :width="1200" sizes="100vw" />
```

A language sees its own files and the files for every language, its own first, so `$page->hero` with `max_files: 1` is the Portuguese banner in Portuguese and the shared one elsewhere. A language with neither falls back along its [fallback chain](/basics/languages#fallback), as text does; with the field's `fallback: none`, it shows nothing. `max_files` counts per language. `$page->getUnformatted('hero')` still holds every file, each with its `language`, and selectors can test it: `hero.language=pt`. From code, [`media.store`](#storing-files-from-code) takes a `language`.

## Downloads per language

When one list mixes files for several languages and other tags, such as sheets in A4 and Letter, tag each file with its language's code (`en`, `pt`). `inLanguage()` keeps the files of the current language; when there are none, it tries the next language of the fallback chain, then the files tagged with no language. `withTags()` keeps the files that have every tag given. In a template's view:

```blade
@php($sheet = $page->downloads->withTags('a4', 'color')->inLanguage()->first())

@if ($sheet)
    <a href="{{ $sheet->url() }}" download>{{ $sheet->description() ?: $sheet->name() }}</a>
@endif
```

`name()` is the name the file was uploaded with, such as `Price list 2027.pdf`. The address uses a stored name made from it, such as `price-list-2027-k3j9w2m8q4z7x1v5.pdf`. A file saved before Lynx kept the uploaded name gives its stored name.

## Videos

A `videos` field holds video files, `mp4 webm mov m4v` by default. Each video can have a poster, the image shown before it plays, and captions in each of the site's languages:

```php
lynx()->fields->create('intro', 'videos', settings: ['max_files' => 1]);
```

In the page editor, the play button on a video's card opens it in a player. Pause it on a frame and click **Use this frame as poster** to store that frame for the page as the poster. **Choose poster**, in the video's details, picks an image from the [media library](#media-library) or uploads one to it. Captions are WebVTT files (`.vtt`), uploaded for each language in the video's details. A video without captions is marked in the editor, as captions are what people who can't hear the sound need to follow it.

In a template's view, `<x-lynx-video>` shows the video with its poster, its controls and a captions track for each language:

```blade
<x-lynx-video :video="$page->intro" />
```

The captions of the language the page is shown in are on by default, or those of the next language along its [fallback chain](/basics/languages#fallback). `autoplay`, `loop` and `muted` add those attributes, and a video that plays by itself is muted, as browsers require: `<x-lynx-video :video="$page->intro" autoplay loop />`. Other attributes, such as `class`, go on the `<video>` tag.

A video without a poster shows its first frame. `$video->poster()` is the poster as an image, with its sizes and focus point, or `null`. `$video->captions()` gives the caption files by language code, each with its `url()`.

To store captions from code, pass the `.vtt` file to `media.store` with the video's field, then set the returned `file` under the language's code in the video's `captions`: `'captions' => ['en' => $stored['file']]`. A file that doesn't start with `WEBVTT` is refused. The `poster` is the `file` of a library image, or of a JPEG stored with `media.store` to the video's field, with its size in `poster_width` and `poster_height`. Saving the page tells the two apart and stores `poster_frame` for a JPEG of the field. Web servers must send `.vtt` files as `text/vtt` for browsers to show them, so check that yours maps the extension.

### Videos from other sites

A video on YouTube, Vimeo, Dailymotion or Loom can live in a `url` field. `<x-lynx-embed>` shows its player in a 16:9 box, loaded when it scrolls into view:

```blade
<x-lynx-embed :url="$page->trailer" />
```

With `as-image`, it shows a picture with a play button instead, and plays the video in a dialog when a visitor clicks it. Closing the dialog stops the video. Visitors' browsers contact the video site only when they press play.

```blade
<x-lynx-embed :url="$page->trailer" as-image :width="1200" sizes="100vw" title="Product tour" />
```

The picture takes `<x-lynx-image>`'s settings (`width`, `height`, `sizes`, `lazy`, `alt`), so it gets its sizes and a `srcset` like your other images. It is the image you pass, such as `:image="$page->cover"`, or else the video's own thumbnail. Lynx downloads that thumbnail once in a queued job (a task Laravel's queue worker runs apart from the request), and stores it in `embeds/` on the public media disk, outside the media library. Until it is stored, the play button shows on a plain box. `title` names the player for screen readers.

An address that is no video of these sites prints nothing, so a template can use the component on any `url` field. Posts on X show a preview in the page editor but not on the site: X doesn't document the address its player uses.

### Posters and captions in the library

A video in the [media library](#media-library) can keep a poster and captions of its own, for every page that uses it. Open the video on the **Media library** screen: its details have **Choose poster** and a captions upload for each language. A page reads them while it has none of its own: its own poster wins, and so do its captions for a language. The page editor shows the library's poster on the card and names the library's captions in the video's details. A video counts as captioned when the page or the library has captions.

From code, `media.update` sets them. Captions are sent as WebVTT text:

```php
use LynxCms\Media\Actions\UpdateMedia;

lynx()->run(UpdateMedia::class, [
    'id' => $video['id'],
    'poster' => $image['id'],
    'captions' => ['en' => file_get_contents($path)],
]);
```

`null` removes the poster, or a language's captions. An image used as a library video's poster counts as used, so **Unused media** leaves it out.

## Audio

An `audio` field holds audio files, `mp3 m4a wav ogg` by default, such as a podcast's episodes or a recorded talk. Each file can have a transcript in each of the site's languages:

```php
lynx()->fields->create('episode', 'audio', settings: ['max_files' => 1]);
```

In the page editor, the play button on a file's card plays it. The transcript is plain text, written in the file's details, with a blank line between paragraphs. A file without a transcript is marked in the editor, as a transcript is what people who can't hear the recording need to follow it.

In a template's view, `<x-lynx-audio>` shows the player, and the transcript in the language the page is shown in, in a `<details>` element visitors open below it:

```blade
<x-lynx-audio :audio="$page->episode" class="w-full" />
```

The transcript falls back along the language's [fallback chain](/basics/languages#fallback), as other texts do. `:transcript="false"` leaves it out, for a template that shows it elsewhere. Other attributes, such as `class`, go on the `<audio>` tag. `$audio->transcript()` returns the text, or an empty string without one.

An audio file in the media library can keep a transcript per language too, in its details on the **Media library** screen or with `media.update` (`'transcript' => ['en' => '...']`). A page reads it for each language it has no transcript in, and the page editor shows it as the placeholder.

To set a page's own transcript from code, save it under the language's code in the file's `transcript`: `'transcript' => ['en' => "First paragraph.\n\nSecond paragraph."]`. A transcript keeps up to 200,000 characters per language, about four hours of speech.

## Fields of each file

A field can give each of its files fields of their own, such as a caption, a copyright line or an author. List existing fields in its `fields` setting, as a [repeater](/basics/field-types#repeater) lists its fields:

```php
lynx()->fields->create('copyright', 'text');
lynx()->fields->create('caption', 'textarea', translatable: true);
lynx()->fields->create('gallery', 'images', settings: ['fields' => [
    ['name' => 'caption'],
    ['name' => 'copyright', 'required' => true],
]]);
```

In the admin, the field's **Fields of each file** tab does the same. Editors fill the fields in each file's details. A translatable field keeps a value per language.

Templates read them on the file, in the current language with fallback:

```blade
@foreach ($page->gallery as $image)
    <x-lynx-image :image="$image" :width="400" :height="300" />
    <p>{{ $image->caption }} <small>{{ $image->get('copyright') }}</small></p>
@endforeach
```

The component does this for you with `figure`. It wraps the image in a `<figure>` and prints the file's `caption` and `copyright` fields in its `<figcaption>`, when the field lists them:

```blade
<x-lynx-image :image="$page->gallery->first()" :width="1200" figure />
```

A field can't list fields that hold items themselves (repeaters, matrices, other images), or a field named like a value every file keeps (`alt`, `description`, `tags` and the like). Removing a field from the list keeps its values on the files.

## Finding pages by their files

Selectors look inside images and files, one item per file. These calls work anywhere in your app: a view, a controller, a job:

```php
lynx()->pages->find('gallery.tags=hero');
lynx()->pages->find('cover.width>=1600');
lynx()->pages->find('gallery.copyright=Reuters');
lynx()->pages->find('template=project, gallery.count=0'); // projects without images
```

See [Finding Pages](/basics/selectors#inside-repeaters-blocks-and-files) for every property.

## Storing files from code

To attach a file from code, such as an image an importer downloads, store it with the `media.store` action, then add the returned entry to the field. The code runs wherever your import does, such as an Artisan command (a `php artisan` command of your app), a queued job or Tinker:

<<< @/snippets/media/store-from-code.php#store{php}

The entry goes in the new file's `values`, next to its description. A field with no files yet reads as `null`, so the example starts from `[]` then.

`media.store` is also a tool of the MCP server and the AI agent, which can pass a URL or the file's contents.

An images field stores JPEG, PNG, GIF, WebP, and AVIF files, recognized from their contents before anything decodes them, so a file named `photo.png` that holds something else is refused. A files field reads each file's content too: content a browser runs, such as HTML, SVG or XML, is refused whatever the file is called, so `report.pdf` holding a web page never reaches the site. On a server that uses ImageMagick (`IMAGE_DRIVER=imagick`), also limit ImageMagick's coders in its `policy.xml` to the raster formats you use, as its project recommends.

When an editor, an MCP client or the agent saves a page, each file its media fields name must be stored in that page's folder (a draft may name the files of the page it belongs to), with an extension the field allows. An images field takes only pictures. The file's size, type and dimensions are read from the file itself, whatever the value says. Superusers and your own code (Artisan commands, jobs, seeders) can save any value, so an import can keep the names another site gave its files.

URLs are downloaded only from public web servers: `http` and `https` on their usual ports, from hosts whose addresses are on the internet, never the server's own network or a cloud's metadata address. Redirects get the same checks, and the download stops once it passes the field's size limit. To download from a host of your own network, such as an asset server, add it to `downloads.allowed_hosts` in `config/lynx-media.php`. `LYNX_MEDIA_URL_DOWNLOADS=false` turns URL downloads off.

## Private files

Files on the public disk have public addresses: anyone with a link can download them, even when the page they belong to is behind a password or open only to members. This holds from the moment a file is uploaded, whatever the page's status: the web server sends files on the public disk without asking Lynx, so an unpublished page's files are kept only by their names, which end in 16 random characters. Files uploaded to the [media library](#media-library) get such names too.

Fields never accept extensions a browser would run as part of the site: HTML, SVG, JavaScript, every XML type (such as `gpx`, `kml` or `rss`), server scripts, and extensions with no known type, which a web server sends without one. Zip a file of such a type to offer it for download. As a second guard, have the web server send the public media folder (`storage/app/public/lynx`, served as `/storage/lynx`) with `X-Content-Type-Options: nosniff` and `Content-Security-Policy: sandbox`. With nginx:

```nginx
location /storage/lynx/ {
    add_header X-Content-Type-Options nosniff always;
    add_header Content-Security-Policy sandbox always;
}
```
 For files that must follow the page, such as paid course materials, turn on the field's **Private** setting. In code, create the field once, like the fields above:

```php
lynx()->fields->create('handouts', 'files', settings: ['private' => true]);
```

A private field's files are stored on the private disk (`LYNX_MEDIA_PRIVATE_DISK`, Laravel's `local` disk by default, which the web server never serves), and their URLs point to Lynx: `/lynx-media/{page id}/{file}`. Lynx serves a file only to someone who may open its page:

- staff whose roles let them view the page, in the admin or on the site;
- visitors, when the page is published, no page gate answers instead, the [visibility rules](/deeper/visibility) allow it, and the page shows the file. A file an editor removed or hid, or one only a draft holds, is for staff only, and so are the sizes made from it.

A gate's answer is the file's answer, so a page behind a password shows its password form, and a members-only page sends guests to sign in. Responses are marked `private` and `noindex`, so shared caches and search engines keep no copy. Images, video, audio, PDFs and plain text open in the browser, sandboxed; other files download. Templates need no change: `$file->url()` gives the right address, and image sizes of private images are made and served the same way.

Turning the setting on or off moves the field's existing files to the other disk, inside the same change: the originals and their image sizes are deleted from the old disk once it is saved, and sizes are made again when next asked for. A field that holds [library](#media-library) files stays public until they are removed from its pages, because pages share them: `fields.update` refuses the change and names the files and the pages that hold them. Files of private fields travel in content packages like any other, and stay private on import.

Private files cost a PHP request each, so keep public images (logos, photos on public pages) in public fields. They also don't work in a [static site export](/modules/static-site), whose pages have no Lynx to ask.

### Temporary links

A temporary link hands one file to whoever holds it, until it runs out, without asking the page's rules. Use it for a gated download: a visitor fills a form, and gets a link to a private report they could not open otherwise. Make the link where you answer the form, such as a controller or an event listener:

```php
$file = $page->report->inLanguage('pt')->first();

$url = $file->temporaryUrl(now()->addDay());
```

The link is signed: changing any part of it, or using it after it expires, gets a 403 answer. The file always downloads, with `Cache-Control: private, no-store` and `noindex`, so no cache or search engine keeps it. Links work for public files too. Anyone you give a link to can pass it on until it expires, so keep the time short and send a new link instead of a long one.

## Media library

The media library lists the site's images, video and audio in one place, with where each one is used. In the admin, **Media library** in the sidebar opens it. Every image, video or audio file a page saves gets a row in the library, and so does a file uploaded to the library itself. Documents, such as PDFs and spreadsheets, stay out: a document in a files field belongs to its page. A file stays in the library when a page stops using it or is deleted, so the page's old files can be found and used again.

To upload a file to the library from code, run `media.store` without a page:

```php
use LynxCms\Media\Actions\StoreMedia;

$file = lynx()->run(StoreMedia::class, [
    'url' => 'https://example.com/press/logo.png',
    'folder' => $pressFolderId,
])->value;
```

Without a `folder`, the file goes in the **Main library**, the library's top level, where every folder starts. Files uploaded for pages start there too.

The result holds the row's `id` and the stored `file`, such as `library/12/logo.png`. An image follows an images field's rules. Video and audio need an extension listed in `library.extensions` in `config/lynx-media.php` (or `LYNX_MEDIA_LIBRARY_EXTENSIONS`), which by default lists `mp4 webm mov m4v mp3 m4a wav ogg`. The file's content decides: a document is refused even when its extension is listed or its name ends in `.mp4`. Types a browser runs, such as `html` or `svg`, are refused too. `library.max_kb` caps the size at 10 MB by default (`LYNX_MEDIA_LIBRARY_MAX_KB`), so raise it for video, along with PHP's `upload_max_filesize` and `post_max_size`.

The **Media library** screen shows the open folder's folders and files, as a grid or a list, newest first. A search looks through every folder, by file name, alt text, description and tag. **Type**, **Unused** and **Missing alt text** narrow the list. The list view shows whether each image has alt text. An image's zoom button in the grid, or its thumbnail in the list, shows it at full size. **Upload** opens a dialog whose files go into the open folder. Images larger than 2560 pixels on a side are scaled down in the browser before they upload, as in an images field. Clicking a file opens its details: its address, alt text and description per language, tags, Decorative switch, focus point and folder. On a site with several languages, the alt text and description sit in language tabs, and an image's tab is marked while its alt text is blank. The **Used in** tab lists the pages that use the file, each opening in a new tab, and holds **Delete file**. Clicking the preview sets the focus point, which crops keep in view. A video or an audio file plays in its details instead, with the browser's controls. A file uploaded for a page links to that page instead, where its details are edited. Pages the editor can't view are counted without their names.

Deleting a file that pages use asks the editor to type `DELETE`, the same word in every language. An unused file asks for a plain confirmation.

These actions manage the library. Each is also a tool of the MCP server and the AI agent:

| Action | Does |
| --- | --- |
| `media.update` | Changes a library file's alt text and description per language, its tags, focus point, Decorative switch and folder, a video's `poster` (a library image's id) and `captions` (WebVTT text by language code), and an audio file's `transcript` by language code. A file uploaded for a page can only change folder: its other details stay on the page. |
| `media.delete` | Deletes a file, its image sizes and its row. A file pages use is refused with a list of those pages until `confirm_used` is true, and always when one of them is a page the user can't view. |
| `media.folders.save` | Adds a folder, or renames or moves one. Folders nest, and two folders beside each other can't share a name. |
| `media.folders.delete` | Deletes an empty folder. |

The `media.*` permissions decide who sees and changes the library. See [Permissions](/admin/permissions).

### Choosing files from the library

Each upload zone of an images or files field has a **Choose from library** button. It lists the files the editor may see that the field takes: images for an images field, video for a videos field, audio for an audio field, and the video and audio of the field's extensions for a files field. A files field that takes only documents has no button. The editor selects files, up to the field's `max_files`, and adds them. In a field with a file per language, a chosen file takes the open tab's language. Private fields have no button, as library files are public.

A page that uses a library file reads its alt text, description, tags, focus point and Decorative switch from its own value first, then from the library. Alt text and description fall back per language, along the language's [fallback chain](/basics/languages#fallback). Changing a library file's alt text changes it on every page that has none of its own, and a page's own text is never overwritten. In the page editor, the library's text shows in the empty boxes as a placeholder. A language without library text of its own shows the default language's.

The focus point works the same way. The editor shows the library's focus point until the editor clicks the image, which sets the page's own, as each page crops the image for its own template. **Use the library's focus point** goes back to it. From code, `'focus' => null` in the file's values clears the page's own.

The Decorative switch works the same way. It shows the library's setting until the editor switches it, which sets the page's own, on or off: a pattern decorative in the library can carry meaning on one page. **Use the library's setting** goes back to it, and `'decorative' => null` does so from code.

Choosing a file that was uploaded for another page makes it a library file. Its details are copied to the library once, and the page it was uploaded for keeps its own. Duplicating a page keeps using the same library files.

From code, an MCP client or the agent, a page's value names a library file by the `file` that `media.store` returned:

```php
use LynxCms\Core\Actions\Pages\SavePage;

lynx()->run(SavePage::class, [
    'id' => $page->id,
    'values' => ['gallery' => [['values' => ['file' => 'library/12/logo.png']]]],
]);
```

`pages.save` reads the file's size, type and dimensions from the library. It refuses a library file without `media.view`, and another page's file without `pages.view` on that page. A file the page already holds is kept, whoever saves it.

Sites that saved files before updating run `php artisan lynx:media:backfill` once. It adds a row for every file pages use and records where each one is used. It then queues a thumbnail for each image, so a queue worker makes them before the Media screen first needs them. Images uploaded to the library get their thumbnail when they are uploaded.

## Cleaning up

Files that no page, draft or revision uses, on the public and the private disk, are deleted by `php artisan lynx:media:prune`, which the scheduler runs daily, once they are a day old. Files in the media library, with their captions, stay until someone deletes them with `media.delete`. The thumbnails of videos from other sites, in `embeds/`, stay too. You can delete one by hand, and Lynx downloads it again when a page shows its video. [Content packages](/deeper/schema-and-content) carry the files of the pages they hold.
