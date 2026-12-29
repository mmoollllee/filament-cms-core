# filament-cms-core

- These rules cover this application's content engine (`Mmoollllee\Cms`): its content types, blocks, fragments and media, not the app's other forms and editors.
- Follow them in new code and in each place you change anyway, even if the app has done it differently so far. Leave the rest of the file alone. Where following them would mean converting stored content, only name the difference.
- Look APIs up in `vendor/mmoollllee/filament-cms/docs`. An app without that package finds them on GitHub: [features](https://raw.githubusercontent.com/mmoollllee/filament-cms/main/docs/FEATURES.md), [customization](https://raw.githubusercontent.com/mmoollllee/filament-cms/main/docs/CUSTOMIZATION.md).

## Model Content

- Go through the options in this order: a core block with layout presets, a fragment, a content type with the listing block, and only then a block of your own.
- Build cards and lists from text blocks with layout presets, not from a block with a repeater. Their icons are registered with `Cms::registerBlockIcons()`.
- Make records that editors add, sort and publish one by one entries of a content type.
- Keep editorial text that appears in several places in a fragment. If a template renders it in a fixed place (`FragmentBlock::renderSlug()`), declare it with `Cms::templateEmbeds()`, so that the page's form links to it.

## Write Your Own Blocks

- Write one only when its content is not maintained in the builder, or when it needs logic of its own. If only the layout goes beyond what core blocks and presets can do, ask first.
- Use one `richEditorWithSource()` field for text and its buttons, not separate text and link fields.
- Build media fields with `MediaField`, and never keep a media item's ID in a `Hidden` field: only `MediaField` checks that the file belongs to the tenant. With the media library active, the alt text comes from there (`MediaUrlResolver::alt()`).
- If a block shows content that is maintained elsewhere, link there from its preview (`ManagementLinks`, `<x-cms::manage-link>`).

## Defaults in Forms

- In the form of a block or a content type, show the value that applies while a field is empty, a default or an inherited one, as its placeholder: `->fallbackPlaceholder($value)`, not `->default($value)`. In a text field the right arrow key takes it over as input. A select needs `native(false)` and is given the label of the option. A field without a placeholder, a checkbox or a toggle, keeps its `default()`.
- Such a field is saved empty. Fall back to the same value where it is printed or used (`$data['size'] ?? 'md'`), so that a later change of the default reaches the content saved before.
- A placeholder that follows another field needs that field to report its change (`live()`), and in a select a `key()` on the section around it: rules 6 and 7 in `vendor/mmoollllee/filament-fallback-placeholder/README.md`.
- Examples and hints ("z. B. …", "Kein Icon") are no defaults: they stay a plain `placeholder()`.
- With `LinkFields`, name the text the template prints for a link without a label (`$link->labelOr('Mehr erfahren')`): `->fallbackLabel('Mehr erfahren')`.

## Query and Print Content

- Query content for the frontend with `visibleTo($tenant, request()->user())`. It keeps to the tenant and to what is published; editors see unpublished entries in the preview only.
- Print rich text from blocks and fragments with `RichText::render()` only. It sanitizes the HTML, fills in shortcodes and protects contact links from spam.

## Mistakes That Raise No Error

- A block that the site's `Cms::allowRootBlocks()` (top level, by default only `section`) or `Cms::allowSectionChildren()` does not list still renders in the frontend but is missing from the builder.
- After a change to a tenant's `site_key` or a blueprint's `urlPathPrefix`, existing entries stay at their old address. `php artisan cms:paths:check` lists them, and `--fix` moves them and leaves redirects. Run it on the server as well, after the deploy.
- Paths, caches and versions come from model events. `saveQuietly()` skips them, and so does a seeder with `WithoutModelEvents`: Laravel's default `DatabaseSeeder` has that trait and passes it on to the seeders it calls.
- With the media library active, a plain file path in a media field renders, but the next save in the panel erases it. Seed images as media library items, the way `MediaLibraryFileAttachmentProvider` files an upload.

## Migrations

- When an update brings a new migration, copy that one file into the app. `vendor:publish --tag=cms-migrations` compares file names only: where the app creates the same tables under other names, it adds them a second time and `migrate` fails.
- Do not edit a published package migration once it has run on a live database.
