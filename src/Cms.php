<?php

namespace Mmoollllee\Cms;

use Closure;
use Filament\Exceptions\NoDefaultPanelSetException;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Mmoollllee\Cms\Contracts\Tenant;
use Mmoollllee\Cms\Filament\CmsPlugin;
use Mmoollllee\Cms\Filament\Resources\Contents\CatchAllContentResource;
use Mmoollllee\Cms\Filament\Resources\Contents\TenantScopedContentResource;
use Mmoollllee\Cms\Sites\Notice\Blueprint as NoticeBlueprint;
use Mmoollllee\Cms\Support\Content\Blocks\Contracts\BuilderBlock;
use Mmoollllee\Cms\Support\Content\Blocks\listing\ListingBlock;
use Mmoollllee\Cms\Support\Content\Blocks\media\MediaBlock;
use Mmoollllee\Cms\Support\Content\Blocks\note\NoteBlock;
use Mmoollllee\Cms\Support\Content\Blocks\section\SectionBlock;
use Mmoollllee\Cms\Support\Content\Blocks\text\TextBlock;
use RuntimeException;

/**
 * The app-facing configuration surface of the CMS engine.
 *
 * Apps register everything structural here from a service provider — models,
 * resources, builder blocks, site discovery, menu locations — following the
 * Cashier/Sanctum `use*Model()` convention instead of a config file. Panel
 * options (path, vite theme, …) are NOT set here: they live on the Panel in
 * the app's PanelProvider, Filament-style.
 *
 *     // app/Providers/CmsServiceProvider.php
 *     public function register(): void
 *     {
 *         Cms::useContentModel(Content::class);
 *         Cms::useTenantModel(Tenant::class);
 *         Cms::useFragmentModel(Fragment::class);
 *
 *         Cms::registerBlocks([...Cms::defaultBlocks(), MyBlock::class]);
 *     }
 *
 * Only environment-driven settings remain in config/cms.php (branding tenant,
 * dev-login prefill, redirect tunables).
 */
class Cms
{
    // -------------------------------------------------------------------------
    //  Abilities — what the engine asks the host app's Gate instead of roles.
    //  The site layer defines them from its roles; a host with its own access
    //  model defines them from that. An undefined ability is refused.
    // -------------------------------------------------------------------------

    /** Administer every tenant's content, not only that of tenants one belongs to. */
    public const ABILITY_ADMINISTER_ALL = 'cms.administer-all-sites';

    /** Create and edit the shared layout presets. */
    public const ABILITY_MANAGE_LAYOUT_PRESETS = 'cms.manage-layout-presets';

    /** Edit rich text as raw HTML (the blocks' HTML tab, the editor's source view). */
    public const ABILITY_EDIT_HTML = 'cms.edit-html';

    /**
     * Whether the user may see a tenant's unpublished content (preview) and edit
     * it: a member of the tenant, or someone allowed to administer every tenant.
     *
     * Only a user of the registered user model counts — an account of another
     * guard is no CMS user, and its id could name somebody else's membership.
     */
    public static function mayEditContentOf(Tenant $tenant, ?Authenticatable $user): bool
    {
        if (! $user instanceof Model || ! is_a($user, static::userModel())) {
            return false;
        }

        return Gate::forUser($user)->allows(self::ABILITY_ADMINISTER_ALL)
            || $tenant->hasUser($user);
    }

    // -------------------------------------------------------------------------
    //  Models — concrete Eloquent classes the engine resolves at runtime
    //  (they implement the Mmoollllee\Cms\Contracts\* interfaces).
    // -------------------------------------------------------------------------

    /** @var class-string|null */
    protected static ?string $contentModel = null;

    /** @var class-string|null */
    protected static ?string $tenantModel = null;

    /** @var class-string|null */
    protected static ?string $userModel = null;

    /** @var class-string|null */
    protected static ?string $fragmentModel = null;

    /** @param  class-string  $model */
    public static function useContentModel(string $model): void
    {
        static::$contentModel = $model;
    }

    /** @param  class-string  $model */
    public static function useTenantModel(string $model): void
    {
        static::$tenantModel = $model;
    }

    /** @param  class-string  $model */
    public static function useUserModel(string $model): void
    {
        static::$userModel = $model;
    }

    /** @param  class-string  $model */
    public static function useFragmentModel(string $model): void
    {
        static::$fragmentModel = $model;
    }

    /**
     * @return class-string
     */
    public static function contentModel(): string
    {
        return static::$contentModel
            ?? throw new RuntimeException('No CMS content model registered. Call Cms::useContentModel() in a service provider.');
    }

    /**
     * @return class-string
     */
    public static function tenantModel(): string
    {
        return static::$tenantModel
            ?? throw new RuntimeException('No CMS tenant model registered. Call Cms::useTenantModel() in a service provider.');
    }

    /**
     * The authenticatable user model. Falls back to the framework auth config
     * when no model was registered explicitly.
     *
     * @return class-string
     */
    public static function userModel(): string
    {
        return static::$userModel ?? config('auth.providers.users.model');
    }

    /**
     * The reusable content-fragment model (implements Contracts\Fragment).
     * Null on installs that don't use fragments.
     *
     * @return class-string|null
     */
    public static function fragmentModel(): ?string
    {
        return static::$fragmentModel;
    }

    /**
     * Whether the app has registered the required concrete models. Until it
     * does, the model-dependent engine wiring (observers, policies) must not run.
     */
    public static function modelsConfigured(): bool
    {
        return static::$contentModel !== null && static::$tenantModel !== null;
    }

    // -------------------------------------------------------------------------
    //  Content resources
    // -------------------------------------------------------------------------

    /** @var class-string|null */
    protected static ?string $resourceBase = null;

    /** @var class-string|null */
    protected static ?string $contentResource = null;

    /**
     * Point the engine at an app-level base class that per-type content
     * resources extend. Site discovery only registers resources extending it.
     *
     * @param  class-string  $resource
     */
    public static function useResourceBase(string $resource): void
    {
        static::$resourceBase = $resource;
    }

    /**
     * @return class-string
     */
    public static function resourceBase(): string
    {
        return static::$resourceBase ?? TenantScopedContentResource::class;
    }

    /**
     * Replace the catch-all "Seiten" resource (registered in the panel and
     * linked by the dashboard widget) with an app subclass.
     *
     * @param  class-string  $resource
     */
    public static function useContentResource(string $resource): void
    {
        static::$contentResource = $resource;
    }

    /**
     * @return class-string
     */
    public static function contentResource(): string
    {
        return static::$contentResource ?? CatchAllContentResource::class;
    }

    // -------------------------------------------------------------------------
    //  Catch-all content form
    // -------------------------------------------------------------------------

    protected static bool $contentPageHeader = false;

    /**
     * Show the opt-in "Titelbereich" page header on the catch-all content form
     * (site resources `use RendersPageHeader` unconditionally instead).
     */
    public static function enableContentPageHeader(bool $enabled = true): void
    {
        static::$contentPageHeader = $enabled;
    }

    public static function hasContentPageHeader(): bool
    {
        return static::$contentPageHeader;
    }

    // -------------------------------------------------------------------------
    //  Site extensions
    // -------------------------------------------------------------------------

    protected static ?string $sitesPath = null;

    protected static ?string $sitesNamespace = null;

    /**
     * Where site extensions live and the root namespace they map to. Defaults
     * to app_path('Sites') / 'App\Sites' — call this only when they live
     * elsewhere (e.g. the package workbench).
     */
    public static function discoverSitesIn(string $path, string $namespace): void
    {
        static::$sitesPath = $path;
        static::$sitesNamespace = $namespace;
    }

    public static function sitesPath(): string
    {
        return static::$sitesPath ?? app_path('Sites');
    }

    public static function sitesNamespace(): string
    {
        return rtrim(static::$sitesNamespace ?? 'App\\Sites', '\\');
    }

    // -------------------------------------------------------------------------
    //  Builder blocks
    // -------------------------------------------------------------------------

    /** @var array<int, class-string<BuilderBlock>>|null */
    protected static ?array $blocks = null;

    /** @var array<string, array<int, string>> */
    protected static array $sectionChildAllowlists = [];

    /** @var array<string, array<int, string>> */
    protected static array $rootBlockAllowlists = [];

    /**
     * The builder blocks offered in the panel — the COMPLETE ordered list
     * (order = picker order), replacing the default set. Compose with
     * {@see defaultBlocks()} to keep the core blocks:
     *
     *     Cms::registerBlocks([...Cms::defaultBlocks(), HintBlock::class]);
     *
     * @param  array<int, class-string<BuilderBlock>>  $blocks
     */
    public static function registerBlocks(array $blocks): void
    {
        static::$blocks = $blocks;
    }

    /**
     * @return array<int, class-string<BuilderBlock>>
     */
    public static function blocks(): array
    {
        return static::$blocks ?? static::defaultBlocks();
    }

    /**
     * The core blocks the package ships.
     *
     * @return array<int, class-string<BuilderBlock>>
     */
    public static function defaultBlocks(): array
    {
        return [
            SectionBlock::class,
            MediaBlock::class,
            TextBlock::class,
            ListingBlock::class,
            // Editor-only, never rendered — last in the picker because it is a
            // note about the page rather than a part of it.
            NoteBlock::class,
        ];
    }

    /**
     * Restrict which child blocks a section allows for the given site key
     * (unrestricted by default).
     *
     * @param  array<int, string>  $blockKeys
     */
    public static function allowSectionChildren(string $siteKey, array $blockKeys): void
    {
        static::$sectionChildAllowlists[$siteKey] = $blockKeys;
    }

    /**
     * The section child-block allowlist for a site key, or null when the site
     * is unrestricted.
     *
     * @return array<int, string>|null
     */
    public static function sectionChildAllowlist(?string $siteKey): ?array
    {
        return static::$sectionChildAllowlists[$siteKey] ?? null;
    }

    /**
     * The top-level blocks the page builder offers for the given site key
     * (defaults to `section` only).
     *
     * @param  array<int, string>  $blockKeys
     */
    public static function allowRootBlocks(string $siteKey, array $blockKeys): void
    {
        static::$rootBlockAllowlists[$siteKey] = $blockKeys;
    }

    /**
     * @return array<int, string>
     */
    public static function rootBlockAllowlist(?string $siteKey): array
    {
        return static::$rootBlockAllowlists[$siteKey] ?? ['section'];
    }

    protected static bool $lazyBlockForms = false;

    /**
     * Load the form of a block with a preview only once it is edited. The builders render
     * every such form hidden behind its preview (inline preview editing); as a lazy schema
     * (Filament's lazyLoaded()) it is a placeholder there until a click on the preview shows
     * it: far less markup and fewer rich editors to start on a long page, one request on a
     * block's first edit. A form that fails validation loads, and opens, by itself
     * ({@see \Mmoollllee\Cms\Filament\Forms\BlockBuilderField}).
     */
    public static function enableLazyBlockForms(bool $enabled = true): void
    {
        static::$lazyBlockForms = $enabled;
    }

    public static function hasLazyBlockForms(): bool
    {
        return static::$lazyBlockForms;
    }

    // -------------------------------------------------------------------------
    //  Editor (prototype for v1.0)
    // -------------------------------------------------------------------------

    /** The engine's own builder view: a click on a block's preview shows its form in place. */
    public const EDITOR_CLASSIC = 'classic';

    /**
     * Filament's own builder: the sections fold to an outline and a block's form opens in a
     * window of its own. No form stands in the page, so a host app can show the website
     * beside the outline and have its texts written there (van-ons/filament-preview).
     */
    public const EDITOR_FILAMENT = 'filament';

    protected static string $editor = self::EDITOR_CLASSIC;

    /**
     * How the block builders are edited: one of the EDITOR_* constants. A prototype to compare
     * the editors for v1.0, read each time a builder is made
     * ({@see \Mmoollllee\Cms\Filament\Forms\BlockBuilder::make()}), so a host app may set it
     * per request. An unknown value keeps the classic editor.
     */
    public static function useEditor(string $editor): void
    {
        static::$editor = ($editor === self::EDITOR_FILAMENT) ? $editor : self::EDITOR_CLASSIC;
    }

    public static function editor(): string
    {
        return static::$editor;
    }

    public static function usesFilamentEditor(): bool
    {
        return static::$editor === self::EDITOR_FILAMENT;
    }

    // -------------------------------------------------------------------------
    //  RichEditor
    // -------------------------------------------------------------------------

    /** @var array<string, string> */
    protected static array $buttonIcons = [];

    /**
     * Icons the RichEditor's button group offers besides its arrows and chevrons
     * (name => label) — a phone on a `tel:` button, say. A name is an icon of the
     * app's blade-icons set with the prefix `icon` (resources/icons/{name}.svg),
     * the set the default icons come from:
     *
     *     Cms::registerButtonIcons(['phone' => 'Telefon', 'mail' => 'E-Mail']);
     *
     * They follow the defaults in the icon select. Repeated calls add up; a name
     * registered again keeps its place and takes the new label. A button whose
     * icon is not offered is drawn without one
     * ({@see \Mmoollllee\Cms\Filament\RichEditor\IconOptions}).
     *
     * @param  array<string, string>  $icons
     */
    public static function registerButtonIcons(array $icons): void
    {
        // A plain list would offer its positions, 0 and 1, as icon names.
        foreach (array_keys($icons) as $name) {
            if (! is_string($name) || $name === '') {
                throw new InvalidArgumentException("Cms::registerButtonIcons() takes icon names as keys and labels as values, e.g. ['phone' => 'Telefon'].");
            }
        }

        static::$buttonIcons = array_replace(static::$buttonIcons, $icons);
    }

    /**
     * The icons the app registered for the button group, without the defaults.
     *
     * @return array<string, string>
     */
    public static function buttonIcons(): array
    {
        return static::$buttonIcons;
    }

    /** @var array<string, string> */
    protected static array $blockIcons = [];

    /**
     * Icons a block may carry (name => label), picked in its "Block-Optionen":
     * the icon of a card or a list entry. Names are icons of the app's
     * blade-icons set with the prefix `icon` (resources/icons/{name}.svg), as for
     * {@see registerButtonIcons()}:
     *
     *     Cms::registerBlockIcons(['leaf' => 'Blatt', 'paw-print' => 'Pfote']);
     *
     * Without any, the block options offer no icon. The text block draws its icon
     * above eyebrow and title as `<span class="block-icon">` — the app styles it
     * (a tinted circle, beside the text in a list). A block whose icon is no
     * longer registered is drawn without one. Repeated calls add up.
     *
     * @param  array<string, string>  $icons
     */
    public static function registerBlockIcons(array $icons): void
    {
        foreach (array_keys($icons) as $name) {
            if (! is_string($name) || $name === '') {
                throw new InvalidArgumentException("Cms::registerBlockIcons() takes icon names as keys and labels as values, e.g. ['leaf' => 'Blatt'].");
            }
        }

        static::$blockIcons = array_replace(static::$blockIcons, $icons);
    }

    /**
     * The icons blocks may carry, in the order registered.
     *
     * @return array<string, string>
     */
    public static function blockIcons(): array
    {
        return static::$blockIcons;
    }

    // -------------------------------------------------------------------------
    //  Template embeds
    // -------------------------------------------------------------------------

    /** @var array<string, array{fragments: array<int, string>, contentTypes: array<int, string>}> */
    protected static array $templateEmbeds = [];

    /** @var array<string, array<int, string>> view => content types it lists from the record's own children */
    protected static array $templateChildren = [];

    /**
     * Declare what a template renders besides the page's own blocks — fragments it
     * pulls in by slug, records of content types it lists — so the content form can
     * point editors to where that content is maintained (the "Außerdem auf dieser
     * Seite" box beside the builder). Content a template composes itself is
     * otherwise invisible in the builder:
     *
     *     Cms::templateEmbeds('content.machine', fragments: ['contact-box'], contentTypes: ['shop.offer']);
     *     Cms::templateEmbeds('*', fragments: ['opening-hours']); // e.g. the footer
     *
     * Keyed by the RESOLVED view name (`TemplateResolver`:
     * site-specific view first, then the shared one) — exactly the view that
     * renders the page. `*` matches every page of a type that has one
     * ({@see embedsForTemplate()}). Repeated calls add up.
     *
     * `children` are the types the template lists from the record's OWN
     * children (`visibleChildren()`) — a section composed of its services,
     * team members or downloads:
     *
     *     Cms::templateEmbeds('acme.content.section-downloads', children: ['acme.download']);
     *
     * They count as embedded content types, and for a type without a page of
     * its own they decide where a record may live: the content form offers
     * only parents whose template lists the type ({@see viewsListingChildren()}).
     * A download filed under any other section saves, shows as published — and
     * never appears on the site. A type with pages of its own shows there
     * wherever it lives, so its parent stays free. `contentTypes` make no such
     * claim: a home page listing the three newest articles, wherever they
     * live, is not where articles belong.
     *
     * @param  string|array<int, string>  $views
     * @param  array<int, string>  $fragments  fragment slugs
     * @param  array<int, string>  $contentTypes  content type keys
     * @param  array<int, string>  $children  content type keys the template lists from the record's children
     */
    public static function templateEmbeds(string|array $views, array $fragments = [], array $contentTypes = [], array $children = []): void
    {
        foreach ((array) $views as $view) {
            $declared = static::$templateEmbeds[$view] ?? ['fragments' => [], 'contentTypes' => []];

            static::$templateEmbeds[$view] = [
                'fragments' => array_values(array_unique([...$declared['fragments'], ...$fragments])),
                'contentTypes' => array_values(array_unique([...$declared['contentTypes'], ...$contentTypes, ...$children])),
            ];

            if ($children !== []) {
                static::$templateChildren[$view] = array_values(array_unique([...static::$templateChildren[$view] ?? [], ...$children]));
            }
        }
    }

    /**
     * The views that list their own children of this type ({@see templateEmbeds()},
     * `children`). Null when `*` declares them: every page lists them, so no
     * page is singled out as their place.
     *
     * @return array<int, string>|null
     */
    public static function viewsListingChildren(string $contentType): ?array
    {
        if (in_array($contentType, static::$templateChildren['*'] ?? [], true)) {
            return null;
        }

        $views = [];

        foreach (static::$templateChildren as $view => $types) {
            if ($view !== '*' && in_array($contentType, $types, true)) {
                $views[] = (string) $view;
            }
        }

        return $views;
    }

    /** Whether any template declares embeds — without, there is nothing to look up. */
    public static function hasTemplateEmbeds(): bool
    {
        return static::$templateEmbeds !== [];
    }

    /**
     * What a view embeds: its own declaration plus the `*` one — unless the
     * record has no page of its own (a notice rendered elsewhere), which no
     * every-page part (a footer) is ever embedded into.
     *
     * @return array{fragments: array<int, string>, contentTypes: array<int, string>}
     */
    public static function embedsForTemplate(string $view, bool $includeEveryPage = true): array
    {
        $none = ['fragments' => [], 'contentTypes' => []];
        $own = static::$templateEmbeds[$view] ?? $none;
        $everyPage = $includeEveryPage ? (static::$templateEmbeds['*'] ?? $none) : $none;

        return [
            'fragments' => array_values(array_unique([...$own['fragments'], ...$everyPage['fragments']])),
            'contentTypes' => array_values(array_unique([...$own['contentTypes'], ...$everyPage['contentTypes']])),
        ];
    }

    // -------------------------------------------------------------------------
    //  Notices (optional)
    // -------------------------------------------------------------------------

    protected static bool $notices = false;

    /**
     * Notice banners ("Hinweise"): the `default.notice` content type — a rich
     * text with a publishing window that disappears on its own, e.g. for
     * company holidays — plus its panel resource. Templates place the live ones
     * with <x-cms::notices />; name those templates in `$on`, and their pages
     * list the notices under "Außerdem auf dieser Seite" ({@see templateEmbeds()}):
     *
     *     Cms::enableNotices(on: ['acme.content.home', 'acme.content.kontakt']);
     *
     * Call it in a service provider's register(): the panel collects its
     * resources, and the blueprint registry its types, once per request.
     *
     * @param  string|array<int, string>  $on  resolved view names that render <x-cms::notices />
     */
    public static function enableNotices(string|array $on = []): void
    {
        static::$notices = true;

        if ($on !== []) {
            static::templateEmbeds($on, contentTypes: [NoticeBlueprint::KEY]);
        }
    }

    public static function hasNotices(): bool
    {
        return static::$notices;
    }

    // -------------------------------------------------------------------------
    //  Media library (optional ralphjsmit/laravel-filament-media-library)
    // -------------------------------------------------------------------------

    protected static bool $mediaLibraryDisabled = false;

    protected static bool $mediaPipeline = false;

    /** @var class-string|null */
    protected static ?string $mediaDriver = null;

    /** @var class-string|null */
    protected static ?string $mediaItemModel = null;

    protected static ?string $mediaDisk = null;

    /** @var array<string, string>|null */
    protected static ?array $mediaFolderNames = null;

    /** @var list<string> */
    protected static array $mediaReferenceKeys = [];

    /** @var list<class-string<Contracts\MediaReferenceSource>> */
    protected static array $mediaReferenceSources = [];

    /**
     * Opt out of the media library integration even when the package is
     * installed (fields fall back to plain uploads, no panel page).
     */
    public static function disableMediaLibrary(bool $disabled = true): void
    {
        static::$mediaLibraryDisabled = $disabled;
    }

    /**
     * Let the engine shape the media library's pipeline: thumbnails through
     * CmsMediaLibraryItemImageGenerator, derivatives without camera metadata,
     * blurred placeholders. The bindings are app-wide, so a host with a pipeline
     * of its own leaves this off; the site layer turns it on.
     */
    public static function useMediaPipeline(bool $enabled = true): void
    {
        static::$mediaPipeline = $enabled;
    }

    public static function usesMediaPipeline(): bool
    {
        return static::$mediaPipeline;
    }

    public static function mediaLibraryDisabled(): bool
    {
        return static::$mediaLibraryDisabled;
    }

    /**
     * Swap the media-library driver (visibility scope, disk, conversions,
     * accepted types). Extend the package default to adjust behavior:
     *
     *     Cms::useMediaDriver(App\Support\Media\MyDriver::class);
     *
     * @param  class-string  $driver
     */
    public static function useMediaDriver(string $driver): void
    {
        static::$mediaDriver = $driver;
    }

    /**
     * @return class-string
     */
    public static function mediaDriver(): string
    {
        // The extensions variant only differs by the opt-in trait of the
        // optional extensions package — chosen at runtime so the base class
        // keeps working on installs without that package.
        return static::$mediaDriver ?? (Support\Media\MediaLibrary::extensionsInstalled()
            ? Support\Media\CmsMediaLibraryDriverWithExtensions::class
            : Support\Media\CmsMediaLibraryDriver::class);
    }

    /**
     * Swap the media item model (must extend the plugin's MediaLibraryItem).
     * The driver re-registers the `filament_media_library_item` morph alias.
     *
     * @param  class-string  $model
     */
    public static function useMediaItemModel(string $model): void
    {
        static::$mediaItemModel = $model;
    }

    /**
     * @return class-string
     */
    public static function mediaItemModel(): string
    {
        return static::$mediaItemModel ?? \RalphJSmit\Filament\MediaLibrary\Models\MediaLibraryItem::class;
    }

    /**
     * The disk media-library uploads are stored on. Defaults to `public` —
     * CMS sites serve media statically; unpublished files are kept from
     * guessing by their directory ({@see Support\Media\PrivateMediaPaths}).
     * Apps that need real access control (policy-gated serving) point this at
     * their own disk.
     */
    public static function useMediaDisk(string $disk): void
    {
        static::$mediaDisk = $disk;
    }

    public static function mediaDisk(): string
    {
        return static::$mediaDisk ?? 'public';
    }

    /**
     * Rename the default per-tenant media folders (key => visible name).
     * Keys: `branding`, `pages`, `documents` — see MediaFolders.
     *
     * @param  array<string, string>  $names
     */
    public static function useMediaFolderNames(array $names): void
    {
        static::$mediaFolderNames = $names;
    }

    /**
     * @return array<string, string>
     */
    public static function mediaFolderNames(): array
    {
        return static::$mediaFolderNames ?? [
            Support\Media\MediaFolders::BRANDING => 'Branding',
            Support\Media\MediaFolders::PAGES => 'Seiten',
            Support\Media\MediaFolders::DOCUMENTS => 'Dokumente',
        ];
    }

    /**
     * Data keys an app's own media fields store under, in blocks, `payload`
     * or `meta` — in addition to the keys named like a media field, which the
     * CMS's own fields all are (`image_path`, `gallery`, `galerie`,
     * `titelbild`, `datenblatt`, … — {@see Support\Media\References\MediaReferenceScanner::MEDIA_KEY_PATTERN}).
     * A saved picker holds a bare id, so the key is what marks it as a media
     * reference: the usage list and the delete protection only see
     * references under a known key (rich-text images need none).
     * Register the names that do not read as media:
     *
     *     Cms::registerMediaReferenceKeys(['portraits', 'hero_left']);
     *
     * @param  list<string>  $keys
     */
    public static function registerMediaReferenceKeys(array $keys): void
    {
        static::$mediaReferenceKeys = array_values(array_unique([...static::$mediaReferenceKeys, ...$keys]));
    }

    /**
     * @return list<string>
     */
    public static function mediaReferenceKeys(): array
    {
        return static::$mediaReferenceKeys;
    }

    /**
     * Models of the app that store media-library ids outside contents and
     * fragments — each as a {@see Contracts\MediaReferenceSource}. The site
     * layer registers its tenant settings, menus and redirects here.
     *
     * @param  list<class-string<Contracts\MediaReferenceSource>>  $sources
     */
    public static function registerMediaReferenceSources(array $sources): void
    {
        static::$mediaReferenceSources = array_values(array_unique([...static::$mediaReferenceSources, ...$sources]));
    }

    /**
     * @return list<class-string<Contracts\MediaReferenceSource>>
     */
    public static function mediaReferenceSources(): array
    {
        return array_values(array_unique([
            Support\Media\References\ContentMediaReferences::class,
            Support\Media\References\FragmentMediaReferences::class,
            ...static::$mediaReferenceSources,
        ]));
    }

    // -------------------------------------------------------------------------
    //  Menus
    // -------------------------------------------------------------------------

    /** @var array<string, string>|null */
    protected static ?array $menuLocations = null;

    /**
     * The menu locations offered in the menu builder (location => label).
     * Single source for the panel plugin AND the cache invalidation — a
     * location registered here is automatically cleared/warmed like the defaults.
     *
     * @param  array<string, string>  $locations
     */
    public static function useMenuLocations(array $locations): void
    {
        static::$menuLocations = $locations;
    }

    /**
     * @return array<string, string>
     */
    public static function menuLocations(): array
    {
        return static::$menuLocations ?? [
            'header' => 'Hauptmenü',
            'footer' => 'Sekundär-Navigation',
        ];
    }

    protected static bool $nestedMenus = false;

    /**
     * Carry one level of child items into Menu::linksForLocation() (as each
     * entry's `children`) and render them in the fallback flyout. Off by
     * default: without it, items an editor nests in the menu builder are
     * dropped and every link array keeps its flat shape.
     */
    public static function enableNestedMenus(bool $enabled = true): void
    {
        static::$nestedMenus = $enabled;
    }

    public static function hasNestedMenus(): bool
    {
        return static::$nestedMenus;
    }

    // -------------------------------------------------------------------------
    //  Frontend
    // -------------------------------------------------------------------------

    protected static ?string $footerTagline = null;

    /**
     * Short claim shown in the shared frontend footer (hidden by default).
     */
    public static function useFooterTagline(?string $tagline): void
    {
        static::$footerTagline = $tagline;
    }

    public static function footerTagline(): ?string
    {
        return static::$footerTagline;
    }

    // -------------------------------------------------------------------------
    //  Host hooks — how an app with its own tenancy, routes and preview tells
    //  the engine what the site layer would otherwise answer.
    // -------------------------------------------------------------------------

    /** @var (Closure(): ?Tenant)|null */
    protected static ?Closure $tenantResolver = null;

    /** @var (Closure(string, array<string, mixed>, ?Tenant): ?string)|null */
    protected static ?Closure $frontendUrlResolver = null;

    /** @var (Closure(Model, string): ?string)|null */
    protected static ?Closure $previewUrlResolver = null;

    /** @var (Closure(Model): bool)|null */
    protected static ?Closure $tenantClosedToGuestsResolver = null;

    /**
     * Where the current tenant comes from when nothing set it on CurrentTenant
     * (the site layer sets it from the host). A host app answers from its own
     * resolution — Filament's tenant in its panel, its own on its frontend.
     *
     * @param  (Closure(): ?Tenant)|null  $resolver
     */
    public static function resolveTenantUsing(?Closure $resolver): void
    {
        static::$tenantResolver = $resolver;
    }

    /** @return (Closure(): ?Tenant)|null */
    public static function tenantResolver(): ?Closure
    {
        return static::$tenantResolver;
    }

    /**
     * How a content path becomes the URL the panel links to ("Öffnen", the
     * path preview, the topbar). Without it the engine asks the site layer's
     * `content.show` route on the current host — wrong for a panel on a host of
     * its own. `$tenant` is the tenant the path belongs to: the record's own where
     * the engine links a record ({@see \Mmoollllee\Cms\Concerns\Content\GeneratesPathAndSlug::getFrontendUrl()}),
     * the request's otherwise.
     *
     * @param  (Closure(string $path, array<string, mixed> $query, ?Tenant $tenant): ?string)|null  $resolver
     */
    public static function resolveFrontendUrlUsing(?Closure $resolver): void
    {
        static::$frontendUrlResolver = $resolver;
    }

    /** @return (Closure(string, array<string, mixed>, ?Tenant): ?string)|null */
    public static function frontendUrlResolver(): ?Closure
    {
        return static::$frontendUrlResolver;
    }

    /**
     * The URL "Vorschau" opens for a record's unpublished state. Without it the
     * engine switches the session-sticky preview mode on the frontend URL — which
     * needs the panel and the site to share a session.
     *
     * @param  (Closure(Model $record, string $path): ?string)|null  $resolver
     */
    public static function resolvePreviewUrlUsing(?Closure $resolver): void
    {
        static::$previewUrlResolver = $resolver;
    }

    /** @return (Closure(Model, string): ?string)|null */
    public static function previewUrlResolver(): ?Closure
    {
        return static::$previewUrlResolver;
    }

    /**
     * Whether guests are kept out of a tenant's pages, whatever their own status
     * says — the site layer answers from its tenants' visibility (archived, open
     * to members only). Without an answer every tenant is open to guests.
     *
     * @param  (Closure(Model $tenant): bool)|null  $resolver
     */
    public static function resolveTenantClosedToGuestsUsing(?Closure $resolver): void
    {
        static::$tenantClosedToGuestsResolver = $resolver;
    }

    public static function tenantClosedToGuests(Model $tenant): bool
    {
        return static::$tenantClosedToGuestsResolver !== null
            && (bool) (static::$tenantClosedToGuestsResolver)($tenant);
    }

    // -------------------------------------------------------------------------
    //  Panel
    // -------------------------------------------------------------------------

    /**
     * The admin panel's route prefix, read from the panel the CmsPlugin sits on
     * (else the registered default panel) so
     * frontend code (404 renderer, tenant-visibility middleware) shares the
     * value the app set via `$panel->path()`. Falls back to 'panel' when no
     * panel is registered (e.g. an unconfigured install).
     */
    public static function panelPath(): string
    {
        try {
            $panel = static::$panelId !== null ? Filament::getPanel(static::$panelId) : Filament::getDefaultPanel();

            return trim($panel->getPath(), '/');
        } catch (NoDefaultPanelSetException) {
            return 'panel';
        }
    }

    /** The panel the content is administered in, when it is not the default one ({@see CmsPlugin}). */
    protected static ?string $panelId = null;

    public static function usePanel(?string $panelId): void
    {
        static::$panelId = $panelId;
    }

    public static function panelId(): ?string
    {
        return static::$panelId;
    }

    // -------------------------------------------------------------------------
    //  Testing
    // -------------------------------------------------------------------------

    /**
     * Reset all registered state (useful between tests — statics survive the
     * per-test app rebuild, unlike config).
     */
    public static function flush(): void
    {
        static::$contentModel = null;
        static::$tenantModel = null;
        static::$tenantResolver = null;
        static::$frontendUrlResolver = null;
        static::$previewUrlResolver = null;
        static::$tenantClosedToGuestsResolver = null;
        static::$panelId = null;
        static::$userModel = null;
        static::$fragmentModel = null;
        static::$resourceBase = null;
        static::$contentResource = null;
        static::$contentPageHeader = false;
        static::$sitesPath = null;
        static::$sitesNamespace = null;
        static::$blocks = null;
        static::$sectionChildAllowlists = [];
        static::$rootBlockAllowlists = [];
        static::$templateEmbeds = [];
        static::$templateChildren = [];
        static::$menuLocations = null;
        static::$nestedMenus = false;
        static::$lazyBlockForms = false;
        static::$editor = self::EDITOR_CLASSIC;
        static::$buttonIcons = [];
        static::$blockIcons = [];
        static::$notices = false;
        static::$footerTagline = null;
        static::$mediaLibraryDisabled = false;
        static::$mediaPipeline = false;
        static::$mediaDriver = null;
        static::$mediaItemModel = null;
        static::$mediaDisk = null;
        static::$mediaFolderNames = null;
        static::$mediaReferenceKeys = [];
        static::$mediaReferenceSources = [];
        Support\Content\Blocks\BuilderBlockRegistry::flushRenderCache();
        Support\Analytics\Umami::flush();
        Support\Media\MediaLibrary::flush();
        Support\Media\MediaUrlResolver::flush();
        Support\Media\MediaFolders::flush();
        Support\Media\MediaReferences::flush();
    }
}
