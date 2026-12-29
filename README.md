# mmoollllee/filament-cms-core

The content engine of [`mmoollllee/filament-cms`](https://github.com/mmoollllee/filament-cms):
content types (blueprints), hierarchical paths and publishing windows, the block builder
(inline preview editing, copy/paste, drag & drop across sections, layout presets), the
RichEditor stack (link picker, HTML preservation, merge tags, media picker), drafts and
preview, versions, editorial locking, fragments and the media integration.

- **Namespace:** `Mmoollllee\Cms\` — shared with the site layer, so code written against
  filament-cms keeps working unchanged.
- **Provider:** `Mmoollllee\Cms\CmsCoreServiceProvider`, auto-discovered.

## Who uses it

- **Sites on filament-cms** get it through that package, which adds the site layer:
  tenant-by-host, memberships and invitations, the admin panel, redirects and 404
  handling, menus, the site shell and its views. Nothing to do here.
- **Apps with their own tenancy and panels** require this package alone and answer what
  the site layer would — see *Embedding* below. `workbench/` is such an app: projects with
  tenancy by id, a default panel of its own and the engine in a second panel.

## Installation

```jsonc
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/mmoollllee/filament-cms-core" },
        { "type": "composer", "url": "https://packages.filamentphp.com/composer" },
        { "type": "vcs", "url": "https://github.com/mmoollllee/filament-builder-extensions" },
        { "type": "vcs", "url": "https://github.com/mmoollllee/filament-fallback-placeholder" }
    ],
    "require": {
        "mmoollllee/filament-cms-core": "^0.26"
    }
}
```

Composer reads repositories from the ROOT composer.json only, so every app declares the
ones the engine's own dependencies need. `awcodes/richer-editor` comes from Filament's
plugin registry and needs an `auth.json` with filamentphp.com credentials.

The schema ships publish-only, under the files' own names:
`php artisan vendor:publish --tag=cms-migrations`. filament-cms publishes its site schema
under the same tag; the two reference each other, and their dates put them in order. The
engine's tables reference the host's `tenants` and `users`, so on a fresh database the
host's migrations for them run first — dated earlier (the workbench's: 2026-01-01), or
with the published files renamed to a later date.

## Embedding

A host app registers its models and answers the engine's questions in a service
provider's `register()`, before its panels are built:

```php
Cms::useContentModel(Page::class);   // on the engine's `contents` table, with its traits
Cms::useTenantModel(Project::class); // implements Contracts\Tenant: hasUser(); `site_key` may be an accessor
Cms::useUserModel(User::class);

Cms::resolveTenantUsing(fn () => Filament::getTenant());          // panel and frontend alike
Cms::resolveFrontendUrlUsing(fn (string $path, array $query, ?Tenant $tenant) => …);
Cms::resolvePreviewUrlUsing(fn (Model $record, string $path) => …); // e.g. a signed URL
Cms::resolveTenantClosedToGuestsUsing(fn (Project $project) => …); // optional: guests kept out
```

Then it authorizes: a policy for its content model (the engine registers none), and the
abilities the engine asks — `Cms::ABILITY_ADMINISTER_ALL` (see every tenant's unpublished
content), `Cms::ABILITY_MANAGE_LAYOUT_PRESETS`, `Cms::ABILITY_EDIT_HTML` (the blocks' HTML tab
and the source view). An undefined ability is refused.

The panel takes the engine as a plugin; the content belongs to its tenant through `tenant()`:

```php
$panel
    ->tenant(Project::class, ownershipRelationship: 'tenant')
    ->plugin(CmsPlugin::make()); // ->richEditor(false) keeps the engine's editor off this panel
```

What the engine leaves alone unless asked: the default panel, the media library's pipeline
(`Cms::useMediaPipeline()`: lean derivatives and placeholders, web videos, the delete guard
on the library's dialogs, unguessable file paths and upload limits — app-wide, so an app with
a media setup of its own leaves it off), the versionable config, tenant access and redirects
(`AddressReservations` holds no address until a site layer binds one).

What it does app-wide: every panel loads the builder styles, which apply inside the engine's
builders only (`.fi-cms-builder`; the host's own keep Filament's look), the async morph
guard, which keeps Livewire from morphing an element whose Alpine component is still loading
(it acts only on an update that early), and the stale answer guard, which keeps the late
answer to a parallel call — an upload field's files, a select's options — from undoing what
arrived meanwhile, such as an open dialog. A page whose calls the server refuses as expired
(419) asks in German whether to load it anew, where Livewire asks in English. Livewire's
`payload.max_nesting_depth` rises to 40 where the app allows less, for the rich editors deep
in the engine's blocks. Once the engine's editor is in play, Tiptap's `link` mark resolves
to the link picker's (class, title, `wire:navigate`) for the rest of that request; the app's
other editors and renders keep theirs until then.

## Guidelines for AI agents

The package ships guidelines for [Laravel Boost](https://github.com/laravel/boost)
([`resources/boost/guidelines`](resources/boost/guidelines)). An app that requires it alone
runs `php artisan boost:update` once by hand and selects `mmoollllee/filament-cms-core`; as a
Composer script the command never asks. Sites on filament-cms get them with that package's own.

## Assets

`php artisan filament:assets` publishes the builder styles and the TipTap extensions.
The TipTap extensions are pre-built into `resources/dist` (`npm run build`).
