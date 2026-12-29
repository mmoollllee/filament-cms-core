<?php

namespace Mmoollllee\Cms;

use Filament\Resources\Events\RecordCreated;
use Filament\Resources\Events\RecordUpdated;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Mmoollllee\Cms\Concerns\HasDraft;
use Mmoollllee\Cms\Console\Commands\CheckContentPathsCommand;
use Mmoollllee\Cms\Console\Commands\MediaPlaceholdersCommand;
use Mmoollllee\Cms\Console\Commands\MediaPruneCommand;
use Mmoollllee\Cms\Console\Commands\MediaSecureCommand;
use Mmoollllee\Cms\Console\Commands\MediaStripMetadataCommand;
use Mmoollllee\Cms\Contracts\AddressReservations;
use Mmoollllee\Cms\Filament\Concerns\ManagesDrafts;
use Mmoollllee\Cms\Filament\Resources\Contents\TenantScopedContentResource;
use Mmoollllee\Cms\Filament\Support\MediaDeleteActions;
use Mmoollllee\Cms\Http\Middleware\RedirectReplacedMedia;
use Mmoollllee\Cms\Sites\ContentBlueprintRegistry;
use Mmoollllee\Cms\Sites\SiteExtensionRegistry;
use Mmoollllee\Cms\Support\Assets\ContentVersionedCss;
use Mmoollllee\Cms\Support\Assets\ContentVersionedJs;
use Mmoollllee\Cms\Support\Content\Blocks\BuilderBlockRegistry;
use Mmoollllee\Cms\Support\Content\LayoutPresetResolver;
use Mmoollllee\Cms\Support\Content\PathConflicts;
use Mmoollllee\Cms\Support\Content\PathGenerator;
use Mmoollllee\Cms\Support\Content\TemplateResolver;
use Mmoollllee\Cms\Support\Locking\Locks;
use Mmoollllee\Cms\Support\Media\BlurredPlaceholderGenerator;
use Mmoollllee\Cms\Support\Media\CmsMediaLibraryItemImageGenerator;
use Mmoollllee\Cms\Support\Media\LibraryVideos;
use Mmoollllee\Cms\Support\Media\MediaDeletionGuard;
use Mmoollllee\Cms\Support\Media\MediaFolders;
use Mmoollllee\Cms\Support\Media\MediaLibrary;
use Mmoollllee\Cms\Support\Media\MediaReferences;
use Mmoollllee\Cms\Support\Media\MediaUrlResolver;
use Mmoollllee\Cms\Support\Media\MetadataFreeFilesystem;
use Mmoollllee\Cms\Support\Media\PrivateMediaPaths;
use Mmoollllee\Cms\Support\Media\ReplacedMedia;
use Mmoollllee\Cms\Support\Media\UploadLimits;
use Mmoollllee\Cms\Support\Preview\PreviewMode;
use Mmoollllee\Cms\Support\Routing\NoAddressReservations;
use Mmoollllee\Cms\Support\Routing\PathNormalizer;
use Mmoollllee\Cms\Support\Tenancy\CurrentTenant;
use Mmoollllee\Cms\Support\TenantCache;
use Mmoollllee\Cms\View\Components\LinkSuggestionsWrapper;
use RalphJSmit\Filament\MediaLibrary\ImageGenerators\MediaLibraryItemImageGenerator;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;
use Spatie\MediaLibrary\MediaCollections\Filesystem as MediaFilesystem;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\ResponsiveImages\TinyPlaceholderGenerator\Blurred;
use Spatie\MediaLibrary\ResponsiveImages\TinyPlaceholderGenerator\TinyPlaceholderGenerator;

/**
 * Boots the content engine (filament-cms-core): the registries and resolvers,
 * the block builder and its views, the RichEditor stack, drafts, versions,
 * locking and the media integration. The cached registries are singletons,
 * request state (the resolved tenant, the request's collision answers and
 * preset cache, the tenant cache generations) scoped bindings — shared within
 * a request or job, flushed between them.
 *
 * Everything that decides what a tenant is — host resolution, branding,
 * memberships, the panel, redirects, menus, the site shell — is booted by the
 * site layer ({@see CmsServiceProvider}).
 */
class CmsCoreServiceProvider extends ServiceProvider
{
    /** The deepest Livewire property path the editor needs: rich text in a section's blocks (see boot()). */
    public const LIVEWIRE_NESTING_DEPTH = 40;

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cms-core.php', 'cms');

        // Request state is bound scoped(), not singleton(): Octane flushes scoped
        // bindings before every request and the queue worker before every job, so
        // none of it can carry one request's tenant — or the answers given about
        // it — into the next. Within a request it is shared all the same; every
        // consumer resolves it lazily through the container.
        $this->app->scoped(CurrentTenant::class);
        // Request-scoped draft-preview flag: set once by ResolveTenantFromHost,
        // read by the HasDraft retrieved-overlay and the frontend badge.
        $this->app->scoped(PreviewMode::class);
        // The tenant cache generations, read once per request ({@see TenantCache}).
        $this->app->scoped(TenantCache::class);
        $this->app->singleton(SiteExtensionRegistry::class);
        $this->app->singleton(ContentBlueprintRegistry::class);
        $this->app->singleton(PathNormalizer::class);
        $this->app->singleton(PathGenerator::class);
        // Shared so one request's conflict answers serve both the form rule and the
        // saving hook, which ask the same question about the same row — and scoped,
        // because they are claims about the table at that moment, not beyond it.
        $this->app->scoped(PathConflicts::class);
        $this->app->singleton(TemplateResolver::class);
        // Request-scoped preset cache: controllers preload() it, blocks resolve()
        // against it. Must be shared, or every resolve() hits an empty cache and
        // returns no classes (no grid layouts, no section headers) — and scoped, or
        // a long-lived worker keeps serving the classes of a preset since edited.
        $this->app->scoped(LayoutPresetResolver::class);

        // Nothing holds an address until the site layer's redirects say otherwise
        // (bindIf: the providers may register in either order).
        $this->app->bindIf(AddressReservations::class, NoAddressReservations::class);

        // The builder blocks offered in the panel, seeded from Cms::blocks()
        // (defaults to the core blocks; apps replace the list via
        // Cms::registerBlocks()). MUST be a singleton — resources resolve it
        // repeatedly and an unshared registry would silently be empty. Resolved
        // lazily, so any provider may register blocks before first panel use.
        $this->app->singleton(BuilderBlockRegistry::class, function (): BuilderBlockRegistry {
            $registry = new BuilderBlockRegistry;

            foreach (Cms::blocks() as $blockClass) {
                $registry->register(new $blockClass);
            }

            return $registry;
        });
    }

    public function boot(): void
    {
        // The content schema (contents/fragments/layout_presets/resource_locks/versions).
        // Publishable rather than auto-loaded: the existing apps already carry their
        // own copies. filament-cms publishes the site layer's schema under the same
        // tag (its cms:install runs it), and the two reference each other both ways —
        // contents → tenants, redirects → contents. So the files keep their own names:
        // only those dates interleave the two sets in a working order, where
        // publishesMigrations() would date each package's files as a block, one wholly
        // before the other. Unchanged names also let a later publish skip what an app
        // already has. A host without the site layer migrates its own `tenants` first.
        $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], 'cms-migrations');

        // Default block views: `blocks::media.preview` (Filament builder previews) and
        // `<x-block::media>` (frontend render). Apps can override individual views by
        // publishing them, or register their own block path for project-specific blocks.
        $blocks = __DIR__.'/../resources/blocks';

        $this->loadViewsFrom($blocks, 'blocks');
        Blade::anonymousComponentPath($blocks, 'block');

        $this->publishes([$blocks => resource_path('views/vendor/blocks')], 'cms-blocks');

        // The engine's views under the `cms` namespace (widgets, panel partials) and
        // the <x-site.*> components the block views render with — registered as a
        // FALLBACK location: the consuming app's own resources/views/components/site/*
        // take precedence (their view path is checked first).
        $views = __DIR__.'/../resources/views';

        $this->loadViewsFrom($views, 'cms');
        $this->app['view']->addLocation($views);
        $this->publishes([$views => resource_path('views/vendor/cms')], 'cms-views');
        $this->publishes([
            $views.'/components/site' => resource_path('views/components/site'),
        ], 'cms-site-components');

        // Styled field wrapper for the ContentPathSuggestions inputs (two-line
        // link suggestions). Filament resolves field wrappers as dynamic Blade
        // components, so the view needs a component alias:
        // ->fieldWrapperView('cms-link-suggestions-wrapper').
        Blade::component(LinkSuggestionsWrapper::class, 'cms-link-suggestions-wrapper');

        // Frontend/error/mail fallback strings under the `cms::` namespace
        // (lang/de + lang/en; the app locale picks the language). A translation
        // namespace holds ONE path, so the engine carries the site layer's strings
        // too. Apps adjust single strings by publishing to lang/vendor/cms.
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'cms');
        $this->publishes([__DIR__.'/../lang' => $this->app->langPath('vendor/cms')], 'cms-lang');

        // Override Filament's builder rendering (builder + block-picker) to add inline
        // preview editing, the inactive-block UI, the block-option badges and the
        // picker's clipboard entry. Copy, paste and dragging blocks between builders
        // themselves come from mmoollllee/filament-builder-extensions (see
        // BlockBuilder::make()).
        //
        // Since Filament 5.7 the Builder ships NO Blade view — it renders PHP-side via
        // toEmbeddedHtml() (HasEmbeddedView). A component with an EXPLICIT view skips
        // the embedded path entirely: the package's BlockBuilder factory pins this
        // namespace's builder view on every CMS builder (see BlockBuilder::make()), and
        // that view renders its block picker from the same namespace. The views get a
        // namespace of their own rather than a path in front of `filament-forms`: since
        // 5.12 Filament counts every path in front of a namespace's own as a published
        // override of its embedded views (ViewComponent::checkForPublishedEmbeddedViewOverride()),
        // which would hand every Builder in the app, host builders included, to the
        // CMS's view. Builders outside the CMS keep Filament's rendering untouched.
        //
        // NOTE: both files are vendored equivalents (baseline filament/filament v5.12.3;
        // the builder view mirrors Builder::toEmbeddedHtml()) with the cms changes
        // wrapped in `cms:start`/`cms:end` markers. Because this shadows vendor
        // rendering, a Filament update changing it would be silently swallowed —
        // tests/Feature/FilamentViewOverrideDriftTest.php hashes the vendor sources and
        // fails loudly when they drift, with re-vendoring instructions.
        $this->app['view']->addNamespace('cms-filament-forms', __DIR__.'/../resources/overrides/filament-forms');

        // Client-side TipTap extensions (the JS halves of the package's PHP TipTap
        // extensions), loaded on demand by the RichEditor via HtmlPreservePlugin /
        // LinkPickerPlugin. Pre-built into resources/dist (`npm run build`);
        // `php artisan filament:assets` publishes them to the app's public dir.
        // ContentVersioned*, not Filament's Js/Css: the default cache-busting
        // version is the installed COMPOSER version, so an asset edited within a
        // release keeps its exact URL and every browser that has already seen it
        // serves the stale copy — see HasContentHashVersion.
        FilamentAsset::register([
            ContentVersionedJs::make('tiptap-html-button', __DIR__.'/../resources/dist/tiptap-extensions/html-button.js')->loadedOnRequest(),
            ContentVersionedJs::make('tiptap-html-div', __DIR__.'/../resources/dist/tiptap-extensions/html-div.js')->loadedOnRequest(),
            ContentVersionedJs::make('tiptap-html-span', __DIR__.'/../resources/dist/tiptap-extensions/html-span.js')->loadedOnRequest(),
            ContentVersionedJs::make('tiptap-link-attributes', __DIR__.'/../resources/dist/tiptap-extensions/link-attributes.js')->loadedOnRequest(),
            ContentVersionedJs::make('tiptap-link-bubble', __DIR__.'/../resources/dist/tiptap-extensions/link-bubble.js')->loadedOnRequest(),
            ContentVersionedJs::make('tiptap-rich-text-surface', __DIR__.'/../resources/dist/tiptap-extensions/rich-text-surface.js')->loadedOnRequest(),
            // On every panel page, ahead of Livewire's script: keeps Livewire from morphing
            // a builder (or rich editor) whose Alpine component Filament still loads, which
            // an update right after page load otherwise does — filling the console with
            // "builderFormComponent is not defined". Plain JS, no build step.
            ContentVersionedJs::make('filament-cms-async-morph-guard', __DIR__.'/../resources/js/async-morph-guard.js'),
            // On every panel page as well: keeps the late answer to a parallel call — an
            // upload field's files, a select's options — from undoing what happened
            // meanwhile: a dialog that had opened closed without saving. A workaround until
            // Livewire keeps the newer state itself: the file says when it can go.
            ContentVersionedJs::make('filament-cms-stale-answer-guard', __DIR__.'/../resources/js/stale-answer-guard.js'),
            // And the third one: a page whose calls the server refuses as expired — after a
            // deploy, or once the session is gone — asks in German whether to load it anew,
            // where Livewire asks in English.
            ContentVersionedJs::make('filament-cms-expired-page', __DIR__.'/../resources/js/expired-page.js'),
            // Precompiled builder UX styles (inactive pill, preview interaction, inline
            // editing) — plain CSS, so every panel works without a custom vite theme.
            ContentVersionedCss::make('filament-cms-builder', __DIR__.'/../resources/css/builder.css'),
            // Precompiled diff styles for the revisions pages (the plugin's own
            // CSS is Tailwind source and would need a custom theme build).
            ContentVersionedCss::make('filament-cms-versionable', __DIR__.'/../resources/css/versionable.css'),
        ], package: 'mmoollllee/filament-cms');

        // Content edits are live at once: a saved or deleted row moves its tenant
        // to a new cache generation once its transaction has committed
        // ({@see TenantCache}), so the engine's path, section and sitemap caches
        // and whatever the site layer caches per tenant rebuild from committed
        // rows. The registered content model is unset until the app calls
        // Cms::use*Model(); skip on an unconfigured install so boot() doesn't fatal.
        if (Cms::modelsConfigured()) {
            $content = Cms::contentModel();
            $content::saved(fn (Model $record) => app(TenantCache::class)->flushAfterCommit($record, $record->getAttribute('tenant_id')));
            $content::deleted(fn (Model $record) => app(TenantCache::class)->flushAfterCommit($record, $record->getAttribute('tenant_id')));
        }

        // Editorial locking reads its timeout from the vendor config, NOT from
        // the plugin: HasLocks::getLockTimeout() consults
        // `filament-resource-lock.lock_timeout` directly, so a value set only
        // on the panel plugin would be dead and every expiry check would fall
        // back to the vendor default of 600s. Bridged here so the model, the
        // lock manager and `clear-expired` all agree.
        config(['filament-resource-lock.lock_timeout' => Locks::timeout()]);

        // Rich text syncs its TipTap document with Livewire as nested data, and in
        // a section's blocks it sits 8 path segments deep before the document even
        // starts (data.blocks.{section}.data.blocks.{block}.data._content_editor).
        // Livewire refuses paths deeper than 10 by default (payload.max_nesting_depth),
        // which would fail every request of the editor. Filament's rich-editor docs
        // suggest 32 for a rich editor near the top of a form; the CMS's sit 8 levels
        // deeper, hence 40 — unless the app allows more already (or sets no limit at
        // all: null).
        $nestingDepth = config('livewire.payload.max_nesting_depth');

        if ($nestingDepth !== null && $nestingDepth < self::LIVEWIRE_NESTING_DEPTH) {
            config(['livewire.payload.max_nesting_depth' => self::LIVEWIRE_NESTING_DEPTH]);
        }

        // Optional media-library integration — wired only when the (commercial)
        // plugin is installed; without it every media field falls back to the
        // classic FileUpload/path behavior.
        if (MediaLibrary::installed()) {
            $this->registerMediaLibrary();
        }

        // The media caches are REQUEST-scoped by contract but live in statics.
        // terminating() runs per request under FPM and long-running runtimes
        // alike (Octane calls Application::terminate() after every request) —
        // without this, a worker would serve stale alt texts/URLs after an
        // editor changes media, and the caches would grow unbounded.
        $this->app->terminating(function (): void {
            MediaUrlResolver::flush();
            MediaFolders::flush();
            MediaReferences::flush();
        });

        // "Änderungen anwenden" clears the applied draft stash. Wired to
        // Filament's RecordUpdated event (EditRecord::save() dispatches it)
        // instead of the afterSave() hook, so a page subclass overriding that
        // common hook cannot silently break draft clearing. The page decides
        // (stale-tab guard) whether the stash may actually be dropped.
        // NOTE: Filament dispatches this as a string event with a payload
        // array — the listener receives (record, data, page), not an object.
        Event::listen(RecordUpdated::class, function ($record, array $data = [], $page = null): void {
            if ($page !== null && in_array(ManagesDrafts::class, class_uses_recursive($page), true)) {
                $page->handleAppliedDraft($record);
            }

            TenantScopedContentResource::releaseTakenOverAddress($record, $page);
        });

        // Same seam for a create: "Adresse übernehmen" is answered on the create form too,
        // and the release must survive a page subclass overriding afterCreate() exactly as
        // the draft clearing above survives an afterSave() override.
        Event::listen(RecordCreated::class, function ($record, array $data = [], $page = null): void {
            TenantScopedContentResource::releaseTakenOverAddress($record, $page);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                CheckContentPathsCommand::class,
            ]);
        }
    }

    /**
     * Media-library plugin wiring (guarded by MediaLibrary::installed()): the
     * pipeline where the app asked for it (Cms::useMediaPipeline()), the usage
     * the CMS's driver shows and guards deletes with, plus the placeholder,
     * prune and metadata commands. Who may touch library items and folders is
     * the app's to say — the site layer registers its policies, a host app
     * keeps its own.
     *
     * Picker UX (upload button, dropzones, extended preview action) is NOT
     * wired here: it comes from the optional
     * mmoollllee/filament-media-library-extensions package, whose service
     * provider applies itself via configureUsing() — the driver default picks
     * up its opt-in trait automatically ({@see Cms::mediaDriver()}).
     */
    protected function registerMediaLibrary(): void
    {
        if (Cms::usesMediaPipeline()) {
            $this->registerMediaPipeline();
        }

        if (Cms::modelsConfigured()) {
            $this->registerMediaReferenceFlush();
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                MediaPlaceholdersCommand::class,
                MediaPruneCommand::class,
                MediaStripMetadataCommand::class,
            ]);
        }
    }

    /**
     * The CMS's media processing, for an app that hands its library to it:
     * lean derivatives and placeholders, web videos, the delete guard on the
     * library's dialogs and model, unguessable file paths, addresses that
     * outlive a replaced file, upload limits. All of it reaches every library
     * file, delete dialog and upload of the app, not only the CMS's fields — so
     * a host app with a media setup of its own leaves it off.
     */
    protected function registerMediaPipeline(): void
    {
        // The driver resolves its thumbnail generator through the container
        // (`app(MediaLibraryItemImageGenerator::class)`), so swapping the
        // binding is what reaches every picker, table column and infolist at
        // once — see the subclass for the guard it adds.
        $this->app->bind(MediaLibraryItemImageGenerator::class, CmsMediaLibraryItemImageGenerator::class);

        // Every derivative reaches the disk through the library's filesystem;
        // this one drops the camera metadata on the way (the original keeps it).
        if (! $this->app->bound(MediaFilesystem::class)) {
            $this->app->bind(MediaFilesystem::class, MetadataFreeFilesystem::class);
        }

        // The stock placeholder generator keeps the source's metadata (see the
        // replacement). The library binds it from config during register(), so
        // swap the binding too — unless the app configured a generator of its own.
        if (config('media-library.responsive_images.tiny_placeholder_generator') === Blurred::class) {
            config(['media-library.responsive_images.tiny_placeholder_generator' => BlurredPlaceholderGenerator::class]);
            $this->app->bind(TinyPlaceholderGenerator::class, BlurredPlaceholderGenerator::class);
        }

        // Videos are re-encoded for the web once, on upload (and on replace) —
        // a .mov from a phone plays in Safari only.
        Event::listen(MediaHasBeenAddedEvent::class, function (MediaHasBeenAddedEvent $event): void {
            LibraryVideos::queueConversionIfNeeded($event->media);
        });

        // A file that is still used is not deleted: the dialogs show where it
        // is used, the driver refuses, and so does the model — registered once
        // every provider has booted, so an item model the app swapped in is
        // the one that is guarded.
        MediaDeleteActions::configure();

        $this->app->booted(function (): void {
            MediaDeletionGuard::registerModelGuard(Cms::mediaItemModel());
        });

        // Private media library: every new library file gets an unguessable
        // directory of its own, and keeps it.
        PrivateMediaPaths::registerPathGenerator();

        $mediaModel = config('media-library.media_model') ?: Media::class;
        $mediaModel::creating(function (Media $media): void {
            LibraryVideos::forgetCarriedStatus($media);
            PrivateMediaPaths::prepareNewMedia($media);
            ReplacedMedia::rememberPredecessors($media);
        });

        // A replaced file's address keeps leading to the item's current file.
        $this->callAfterResolving(HttpKernel::class, function (HttpKernel $kernel): void {
            if ($kernel instanceof Kernel) {
                $kernel->pushMiddleware(RedirectReplacedMedia::class);
            }
        });

        // 128 MB uploads by default (media library and Livewire alike), unless
        // the app set its own limits.
        UploadLimits::apply();

        if ($this->app->runningInConsole()) {
            $this->commands([
                MediaSecureCommand::class,
            ]);
        }
    }

    /**
     * Writes that can change where library files are used — a page, a
     * fragment — make the usage list and the delete guard answer from what
     * was just saved; the site layer does the same for its own models
     * (tenant settings, menus, redirects). Draft stashes write past the model
     * events and renew it themselves ({@see HasDraft}).
     */
    protected function registerMediaReferenceFlush(): void
    {
        foreach (array_filter([Cms::contentModel(), Cms::fragmentModel()]) as $model) {
            $model::saved(static function (): void {
                MediaReferences::renew();
            });
            $model::deleted(static function (): void {
                MediaReferences::renew();
            });
        }
    }
}
