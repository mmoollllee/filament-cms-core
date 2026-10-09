<?php

namespace Mmoollllee\Cms\Filament;

use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Panel;
use Mmoollllee\Cms\Cms;
use Mmoollllee\Cms\Filament\Resources\Fragments\FragmentResource;
use Mmoollllee\Cms\Filament\Resources\LayoutPresets\LayoutPresetResource;
use Mmoollllee\Cms\Filament\Resources\Notices\NoticeResource;
use Mmoollllee\Cms\Filament\RichEditor\CmsRichEditor;
use Mmoollllee\Cms\Sites\SiteExtensionRegistry;

/**
 * The content engine in a panel the host app owns.
 *
 *     $panel->plugin(CmsPlugin::make());
 *
 * Registers the content resource (Cms::contentResource()), the site
 * extensions' resources, fragments (when a fragment model is configured), the
 * notices (when enabled) and the layout presets, and points the engine's
 * panel-relative behaviour (Cms::panelPath(), preview) at this panel. The
 * engine's RichEditor ({@see CmsRichEditor}) applies to the RichEditors of this
 * panel only; `->richEditor(false)` leaves them alone.
 *
 * Sites on filament-cms do not use it: BasePanelProvider composes their panel.
 */
class CmsPlugin implements Plugin
{
    protected bool $richEditor = true;

    protected bool $layoutPresets = true;

    /** @var array<int, class-string> */
    protected array $resources = [];

    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'filament-cms';
    }

    /** Apply the engine's RichEditor to every RichEditor of this panel. */
    public function richEditor(bool $enabled = true): static
    {
        $this->richEditor = $enabled;

        return $this;
    }

    /** Register the layout preset resource (visible to Cms::ABILITY_MANAGE_LAYOUT_PRESETS). */
    public function layoutPresets(bool $enabled = true): static
    {
        $this->layoutPresets = $enabled;

        return $this;
    }

    /**
     * Further resources to register with the engine's, e.g. an app's own
     * subclass of the content resource in place of Cms::contentResource().
     *
     * @param  array<int, class-string>  $resources
     */
    public function resources(array $resources): static
    {
        $this->resources = $resources;

        return $this;
    }

    public function register(Panel $panel): void
    {
        Cms::usePanel($panel->getId());

        $panel->resources([
            ...($this->resources !== [] ? $this->resources : [Cms::contentResource()]),
            ...(Cms::fragmentModel() !== null ? [FragmentResource::class] : []),
            ...(Cms::hasNotices() ? [NoticeResource::class] : []),
            ...($this->layoutPresets ? [LayoutPresetResource::class] : []),
            ...app(SiteExtensionRegistry::class)->allResources(),
        ]);

        // Registered here, not in boot(): Filament boots a panel's plugins only when
        // a request sets the panel up, and a RichEditor made elsewhere (a test, a
        // console render) must still be configured. Each component asks which panel
        // it is made in.
        if ($this->richEditor) {
            $panelId = $panel->getId();

            RichEditor::configureUsing(function (RichEditor $component) use ($panelId): void {
                if (Filament::getCurrentPanel()?->getId() === $panelId) {
                    CmsRichEditor::configure($component);
                }
            });
        }
    }

    public function boot(Panel $panel): void {}
}
