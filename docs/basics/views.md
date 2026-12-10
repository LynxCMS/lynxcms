---
title: Views
description: Render pages with Blade, print fields, list pages, switch languages, render blocks and use your own routes.
---

# Views

Every page on your site is drawn by a Blade view you write, with the layouts, components and `@include`s you already use in Laravel. Lynx finds the right view for each page and hands it the page, so the view only prints the page's fields.

This page shows where a page's view lives, how to print its fields, how to list and link other pages, and the Blade helpers Lynx adds for languages, blocks and texts editors can change.

## How a page is rendered

Lynx registers one catch-all route after your app's routes: a route that answers every URL your own routes don't. For each request it reads the language from the URL prefix, finds the page by its path, checks that the visitor may see it, and renders the view named after the page's template:

| Template | View |
| --- | --- |
| `post` | `resources/views/templates/post.blade.php` |
| `blog` | `resources/views/templates/blog.blade.php` |
| `home` | `resources/views/templates/home.blade.php` |

The view receives the page as `$page`. A template without a view renders with Lynx's own `lynx::page`, which lists the page's fields, so a new template shows something before you write its view. With `APP_DEBUG` on, that page also names the view to create and the command that starts it, [`lynx:make:view`](#starting-a-view); visitors of a live site never see the note.

Your editor and PHPStan don't know which fields a template has, so `$page->summary` is untyped to them at first. `php artisan lynx:ide-helper` writes a file that gives PhpStorm and VS Code autocomplete for every field, with its type, and `php artisan lynx:phpstan` does the same for PHPStan. Run them again after changing fields ([Static analysis](/deeper/custom-field-types#static-analysis)).

```blade
{{-- resources/views/templates/post.blade.php --}}
<x-layout :page="$page">
    <h1>@field($page->title)</h1>
    @field($page->body)
</x-layout>
```

Layouts, components, `@include` and the rest of Blade work as usual. [Your First Site](/getting-started/first-site#writing-views) builds a layout component step by step.

### Starting a view

`lynx:make:view` writes a first view for a template, with each of its fields printed the way its type reads: text with `@field`, dates formatted, related pages and repeater items in loops, images with `<x-lynx-image>` and blocks with `@matrix`:

```bash
php artisan lynx:make:view course --layout=layouts.site
php artisan lynx:make:view --all
```

`--layout` wraps the view in your layout component, which receives `$page`. `--all` writes a view for every template whose pages have none, and leaves the views you have alone. An existing view is never replaced without `--force`.

The view follows the template's order and sections. Fields on editor tabs other than Content, such as the SEO module's, usually belong in the page's head rather than its body, so the view names them in a comment instead; `--all-tabs` prints them too. A password field is never printed. The view is a start: change it as you like, since Lynx never writes it again.

## Printing fields

Fields are properties of the page: `$page->title`, `$page->published_on`, `$page->related`.

Print text fields with **`@field`**:

```blade
<h1>@field($page->title)</h1>
@field($page->body)
```

`@field` escapes plain text and prints the cleaned HTML of rich text fields. When a value comes from another language, because the page isn't translated yet, it wraps the value in an element with that language's `lang` attribute, so browsers, search engines and screen readers read it correctly. `{{ $page->title }}` also prints the value, without that marking.

You can test any value in `@if`, or give it a default with `?:` and `??`:

- An empty text field reads as `null`, so `@if ($page->subtitle)`, `$page->subtitle ?: 'None'` and `??` work. A translatable field is empty when no language in the visitor's fallback chain has a value, even if another language does. A filled text field is a value object; cast it to compare it with a string: `(string) $page->subtitle === 'News'`.
- A page reference that holds one page reads as that page or `null`: `{{ $page->category?->title }}`. One that holds several reads as a list of pages.
- A field the page's template doesn't have reads as `null`, so partials shared by several templates can use `$page->subtitle ?? ''` safely.
- In debug mode (`APP_DEBUG`), reading a field that doesn't exist at all, usually a typo such as `$page->titel`, writes a warning to the log.

[Field Types](/basics/field-types) shows what each type reads as: dates are Carbon dates, choices print their label, images have sizes, and so on.

## Page details and links

Besides its fields, a page has:

| Property or method | Gives |
| --- | --- |
| `$page->url` | Its URL in the current language. |
| `$page->localUrl('pt')` | Its URL in another language. |
| `$page->name()` | Its URL name in the current language. |
| `$page->parent()`, `$page->children()` | The page above it, and the pages below it. |
| `$page->id` | Its id. |

To link to another page, find it by its path:

```blade
<a href="{{ lynx()->pages->get('/contact')->url }}">Contact</a>
```

Paths are written in the default language, so `/contact` finds the page even when the visitor reads the Portuguese site, and `->url` gives the Portuguese address.

## Listing pages

Use a [selector](/basics/selectors) to list pages. `$page->children()` lists the pages under a page, and `lynx()->pages->find()` searches the whole site:

```blade
@foreach ($page->children('sort=-published_on, limit=10') as $post)
    <a href="{{ $post->url }}">@field($post->title)</a>
@endforeach

@foreach (lynx()->pages->find('template=event, starts_on>=today, sort=starts_on, limit=3') as $event)
    <p>@field($event->title), {{ $event->starts_on->isoFormat('LL') }}</p>
@endforeach
```

Both return a `PageArray`, which you can loop, count and filter. `implode()` joins one field of each page into a text, or what a closure returns for each page:

```blade
{{ $page->topics->implode(', ', 'title') }}
{{ lynx()->pages->find('template=post')->filter(fn ($post) => $post->featured)->implode(' · ', fn ($post) => $post->name()) }}
```

Lists leave out unpublished and hidden pages, and pages the visitor may not see. Fields load the first time a template reads them, in one query for the whole list, so listing fifty pages with their summaries costs one query for the summaries, not fifty.

## Languages

The request's language decides which value of each translatable field you get, and which URLs pages have. The tags below and the language switcher usually go in your layout component, such as `resources/views/components/layout.blade.php`.

```blade
<html lang="{{ lynx()->languages->current()->appLocale() }}">
<head>
    @hreflang($page)
</head>
```

`@hreflang($page)` adds an alternate link for every language the page is published in, for search engines. A language switcher links to the page in each of those languages:

```blade
@if (lynx()->languages->isMultilingual())
    <nav aria-label="Languages">
        @foreach (lynx()->languages->switcher($page) as $link)
            <a href="{{ $link['url'] }}" @if ($link['isCurrent']) aria-current="page" @endif>
                {{ $link['language']->name }}
            </a>
        @endforeach
    </nav>
@endif
```

The switcher keeps the query string, such as filters or a draft preview, while `@hreflang` leaves it out, so search engines see one URL per language. [Languages](/basics/languages) covers fallback and the current language.

## Matrix blocks

A [matrix field](/basics/field-types#matrix) holds a list of blocks that editors add and reorder, each of a type you define, such as a quote, an image or a video. In the template's view, `@matrix` renders each block with the view of its type:

```blade
@matrix($page->blocks)
```

A `quote` block on a page that uses the `project` template renders `resources/views/templates/fields/blocks/project/quote.blade.php` if it exists, and otherwise `templates/fields/blocks/quote.blade.php`. The block's view receives `$block`, `$page` and `$loop`:

```blade
{{-- resources/views/templates/fields/blocks/quote.blade.php --}}
<blockquote>
    @field($block->quote)
    <cite>{{ $block->cite }}</cite>
</blockquote>
```

`php artisan lynx:make:view` writes a starting view for each block type of a template's matrix fields along with the template's view, its fields read from `$block`, and fills in the missing ones when the template's view already exists. Block views that exist are kept unless you add `--force`, and `--no-blocks` skips them. With `APP_DEBUG` on, a block without a view leaves an HTML comment naming the view to create. For full control, loop over `$page->blocks` yourself; `$block->type()` gives each block's slug.

## Livewire components

Pages render with Blade, so a template can use any [Livewire](https://livewire.laravel.com) component of your app, like any other Blade view:

```blade
<livewire:newsletter-signup />
<livewire:course-filter :page-id="$page->id" />
```

Components on Lynx pages can use the `LynxCms\Core\Livewire\UsesLynxPage` trait. Livewire sends its updates to its own URL, without the page's language prefix; the trait remembers the visitor's language and restores it on every update, so `__()` and page fields stay in that language. Pass the page's id as `page-id`, as above, and `$this->page()` returns the page. The component's class goes in `app/Livewire/CourseFilter.php`:

```php
use Livewire\Component;
use LynxCms\Core\Livewire\UsesLynxPage;

final class CourseFilter extends Component
{
    use UsesLynxPage;

    public function render()
    {
        return view('livewire.course-filter', [
            'courses' => $this->page()?->children('template=course, sort=title'),
        ]);
    }
}
```

A lazy component (`lazy`, which Livewire renders once it scrolls into view) mounts in that later request too, so it can't see the page's language. Pass the language with the page:

```blade
<livewire:course-filter :page-id="$page->id" :lang="lynx()->languages->current()->code" lazy />
```

### Components editors choose

A [`component` field](/basics/field-types#component) lets editors place one of your registered Livewire components on a page and fill in its settings. Render it in the template's view with `@lynxComponent`, giving the page and the field's name:

```blade
@lynxComponent($page, 'enrol')
```

## Editable template-wide or site-wide texts

`Site Texts` are translatable texts you write in a view file (a template or layout). They show up in the admin right away, and editors can change them there. Without them, that wording would sit in language files, which are fine for developers but hard for editors to reach. Site Texts give editors the "static" text directly.

Use them for text that rarely changes and belongs to the template rather than to one page, such as the copyright line in the footer.

```blade
<h1>@string('hero.title', 'We make films', label: 'Hero title')</h1>
<a href="/contact">@string('cta.contact', 'Get in touch')</a>
<p>@string('hero.intro', 'We tell stories with **pictures**.', format: 'markdown')</p>
<footer>@string('footer.note', '© Example Studio', scope: 'site')</footer>
```

Once you add a `@string` to a template (in `resources/views/templates`), editors can change it in the admin right away. Lynx reads the template's view, the views it includes, and the [block views](#matrix-blocks) of the matrix fields it has, for the block types it offers. They edit it per language in the page's Texts tab, or under Site texts for strings with `scope: 'site'`, which every page shares. Strings in views under a layouts folder are site strings unless they say `scope: 'page'`, so a layout's footer note is one text for the whole site.

A `@string` can also be set to hold a default value per language: `@string('hero.title', ['en' => 'We make films', 'pt' => 'Fazemos filmes'])`.

The text in the view stays the default: Lynx saves a text only once an editor changes it, and never copies the default into the database. So when you change the default in the view, every page whose text no editor has touched shows the new one, and pages where an editor changed it keep their edit.

Write the key, the default text and options such as `label:` and `scope:` as quoted strings, never as variables or other code. Lynx reads them from the view file without running it, which is how the admin knows the texts before any page renders. A call such as `@string($key, $title)` can't be read that way, and `lynx:strings:scan` reports it. Only `replace:` takes code (see [Values in texts](#values-in-texts)).

### Checking your strings

The command `php artisan lynx:strings:scan` lists every string the views declare and reports problems. It prints each template with the number of strings it has:

```
+---------------------+--------------+--------------+
| Template            | Page strings | Site strings |
+---------------------+--------------+--------------+
| contact             | 3            | 3            |
| home                | 6            | 3            |
| news                | 0            | 3            |
| not-found           | 0            | 4            |
| office              | 0            | 6            |
| page                | 0            | 3            |
| post                | 0            | 4            |
| practice-area       | 0            | 5            |
+---------------------+--------------+--------------+
```

### Values in texts

A text that holds a value, such as a name or a time, marks it with a placeholder, as Laravel's translations do, and `replace:` gives the values. Editors move the placeholder where their language wants it:

```blade
<p>@string('rooms.free', ['en' => ':room is free until :time.', 'fr' => 'La salle :room est libre jusqu\'à :time.'], replace: ['room' => $room->title, 'time' => $until])</p>
```

`:Room` capitalizes the value and `:ROOM` upper-cases it. Values are escaped like the text. `replace:` is the one argument that may be code; the Texts tab lists the placeholders each text uses and asks editors to keep them.

### Texts in Livewire components

A template that places a Livewire component, with `<livewire:book-a-room />` or `@livewire('book-a-room')`, also declares the strings of the component's view, `livewire/book-a-room.blade.php` by Livewire's convention, so they show in the page's Texts tab. Page texts need the page: give the component's view a `$page` variable, for example by passing the page's id to the component and loading it in `render()`. Without one, page texts show their default.

A page's own texts are part of the page: while it has a draft, the Texts tab edits the draft, and revisions keep and restore them. Site texts are shared, so they are always live.

## The settings page

Site-wide content that editors change, such as a footer text or social links, belongs on a settings page: a template named `settings`, with `has_url: false` and `singleton: true`, and its one page. Read it anywhere with `lynx()->settings()`:

```blade
<footer>@field(lynx()->settings()?->footer_text)</footer>
```

`lynx()->settings('shop_settings')` reads the page of another singleton template.

## The page not found

A URL that matches no page shows the **page not found** with status 404: a page in the tree, so editors write its text like any other page's, in every language. `lynx:install` creates it at `/not-found/` with a `not-found` template that only has a title. It is a system page: it can't be deleted or moved, and it stays out of lists, searches and the sitemap.

Give it a view like any template, and add fields to the template for whatever the page should say:

```blade
{{-- resources/views/templates/not-found.blade.php --}}
<x-layout :page="$page">
    <h1>{{ $page->title }}</h1>
    @field($page->body)
    <a href="/">Back to the home page</a>
</x-layout>
```

Superusers can pick another page, or none, under **Settings > General** in the admin, which marks the chosen page in the tree. Without one, and for JSON requests and the admin's own screens, Laravel's `errors/404` view answers as usual. If the page's view fails, the error is reported and Laravel's 404 answers instead. The same choice is the `pages.set_not_found` action, which you can run once in `php artisan tinker` or a seeder:

```php
use LynxCms\Core\Actions\Pages\SetNotFoundPage;

lynx()->run(SetNotFoundPage::class, ['page' => '/oops/']); // or null for none
```

Sites installed before this existed get the page the next time `php artisan lynx:install` runs; it does nothing once someone has chosen a page, or none.

## Showing an edit link to editors

A view can show a link to the page editor to the people allowed to edit the page, and to no one else:

```blade
@can('lynx.pages.edit', $page)
    <a href="{{ route('lynx.admin.pages.edit', $page->id) }}">Edit this page</a>
@endcan
```

The `lynx.admin.pages.edit` route comes with `lynxcms/admin`; on a site without the admin, leave the link out. `LynxCms\Admin\Editor\FieldAddress::url($page, 'body')` links to one field instead, opening the editor on its tab and scrolled to it, and takes an `item:` key for a repeater or matrix item, or for one file of an images or files field, whose details then open, and a `language:` code.

`@can` is Laravel's Blade directive for authorization checks. Lynx answers it for every permission listed in [Roles and permissions](/admin/permissions), written with a `lynx.` prefix: `lynx.pages.publish`, `lynx.pages.delete`, or a module's own, such as `lynx.forms.view`. `@cannot` and `Gate::allows()` work the same way.

The answer follows the user's roles:

- **Pass the page.** A grant can be limited to some templates or to a branch of the page tree, and Lynx checks those limits against the page you pass. Without a page, `@can('lynx.pages.edit')` is true for anyone who may edit some page, so an editor of the courses section would see the link on every page.
- **Superusers** always see the link.
- **Visitors** who are not signed in never see it.
- **Users without a role** never see it.

Hiding the link does not protect the page. The editor checks permissions again: users who may only view the page see it read only, users who may not view it get a 403 page, and saving is refused without `pages.edit` for that page.

With the [page cache](/modules/page-cache), signed in users always get a freshly rendered page, and pages rendered for them are never stored. Visitors never receive a copy that shows an editor's link.

## Drafts and old URLs

Editors preview a page's draft at its URL with `?preview=draft`; templates need no changes for it. When an editor renames or moves a page, its old URLs redirect to the new one, in every language. See [Publishing](/basics/publishing).

## Using your own routes

Lynx's route serves every URL your routes leave free, so a controller of your own at `/account` keeps working. To serve pages entirely from your own routes, turn Lynx's route off with `LYNX_ROUTES=false` and load pages yourself in `routes/web.php`:

```php
Route::get('/news/{name}', function (string $name) {
    $post = lynx()->pages->findOne("parent=/news/, name={$name}, include=hidden") ?? abort(404);

    return view('templates.post', ['page' => $post]);
})->where('name', '[a-z0-9-]+');
```

The `where()` pattern checks the name before it goes into the selector ([Visitor Input](/basics/visitor-input#values-in-a-selector)). `findOne()` leaves out unpublished posts and posts the visitor may not see, which `get("/news/{$name}")` would return. `include=hidden` keeps hidden posts, which open at their address as they do on Lynx's own route.

Livewire components on these pages work as described in [Livewire components](#livewire-components).
