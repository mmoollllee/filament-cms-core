<?php

namespace Mmoollllee\Cms\Filament\RichEditor;

use Awcodes\RicherEditor\Plugins\EmbedPlugin;
use Awcodes\RicherEditor\Plugins\IdPlugin;
use Awcodes\RicherEditor\Plugins\SourceCodePlugin;
use Filament\Forms\Components\RichEditor;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Mmoollllee\Cms\Cms;
use Mmoollllee\Cms\Filament\RichEditor\Blocks\ButtonGroupBlock;
use Mmoollllee\Cms\Filament\RichEditor\Blocks\NavigationCardGroupBlock;
use Mmoollllee\Cms\Support\Media\MediaLibrary;
use Mmoollllee\Cms\Support\Media\MediaLibraryFileAttachmentProvider;
use Mmoollllee\Cms\Support\Shortcodes;
use Mmoollllee\FilamentConsentControl\Filament\ConsentIframePlugin;

/**
 * The engine's RichEditor: the awcodes/richer-editor plugins, the link picker,
 * the custom blocks, HTML preservation, the merge tags, the Mediathek and the
 * standard toolbar. The site layer applies it to every RichEditor of its panel
 * (BasePanelProvider); a host app applies it through CmsPlugin, to its own
 * panel only.
 *
 * The source view is offered to users the Gate lets edit HTML
 * ({@see Cms::ABILITY_EDIT_HTML}). Stored HTML is re-parsed by TipTap on render
 * either way, so this keeps raw markup out of an editor's hands, it does not
 * sanitize.
 */
class CmsRichEditor
{
    public static function configure(RichEditor $component): void
    {
        // Optional consent-gated iframe embeds: wired only when the project installs
        // mmoollllee/filament-consent-control. The engine offers the integration;
        // the consent config/policy stays in the project (multi-tenant friendly).
        $consentEnabled = class_exists(ConsentIframePlugin::class);

        // Read per component, not once at boot: an app that calls
        // Cms::disableMediaLibrary() afterwards must not still get the library wiring.
        $mediaLibraryEnabled = MediaLibrary::enabled();

        $editsHtml = Gate::allows(Cms::ABILITY_EDIT_HTML);

        $plugins = [
            ...($editsHtml ? [SourceCodePlugin::make()] : []),
            IdPlugin::make(),
            LinkPickerPlugin::make(),
            // Before the embed: both nodes claim an <iframe> with the same priority, in
            // PHP and in JS, and the first one registered wins. The embed takes any
            // iframe, and knows neither its category nor its `data-src`.
            ...($consentEnabled ? [ConsentIframePlugin::make()] : []),
            EmbedPlugin::make(),
            // Keeps class-carrying <div>/<span> HTML intact through TipTap's
            // HTML→JSON→HTML roundtrip (the blocks' HTML tab depends on it), and
            // marks the editing surface `.richtext` from JS — never re-add that
            // class with extraInputAttributes(): it lands on the container that
            // also holds the side panels, and rearranges the editor UI.
            HtmlPreservePlugin::make(),
        ];

        // Editor uploads become Mediathek items rather than loose files on a
        // disk path, so every image on the site is managed the same way no
        // matter which field it entered through.
        //
        // The provider has to be attached TWICE, because the two ends find
        // it differently. The renderer reads it off a plugin. The editor
        // does not: `RichEditor::getFileAttachmentProvider()` goes through
        // `getContentAttribute()`, which is null unless the MODEL implements
        // HasRichContent and registers the attribute — and CMS rich text
        // lives inside a `blocks` builder, never as a model attribute. So on
        // the editor side the closures are wired directly; without them the
        // provider is silently absent, every id fails the disk lookup and
        // each image renders with its bare id as the src.
        if ($mediaLibraryEnabled) {
            $provider = MediaLibraryFileAttachmentProvider::make();

            // The only plugin here implementing HasFileAttachmentProvider,
            // and so the one the renderer resolves URLs through. MediaPlugin
            // below has a getFileAttachmentProvider() method but does not
            // implement that interface, so it is never consulted for one.
            $plugins[] = MediaLibraryAttachmentPlugin::make();

            // Insert an image by PICKING one from the Mediathek — the same
            // MediaPicker the media fields use, so an editor meets one
            // library everywhere instead of a bare upload box in the editor
            // and a picker two fields down. It also carries the item's alt
            // text and lets a conversion be chosen. Its modal uploads too
            // (SelectFileAction builds the topbar with `uploadAction(true)`),
            // which is why no separate upload button is wired below.
            //
            // Registered on the component rather than the model, for the
            // reason given above; only its PROVIDER would have needed the
            // model route, and that half is covered by the closures.
            $plugins[] = MediaLibraryPickerPlugin::make();

            $component
                ->getFileAttachmentUrlUsing(fn (mixed $file): ?string => $provider->getFileAttachmentUrl($file))
                ->saveUploadedFileAttachmentUsing(
                    fn (TemporaryUploadedFile $file): mixed => $provider->saveUploadedFileAttachment($file),
                );
        }

        // Toolbar's last group; the consent-iframe button slots in next to embed.
        $embedGroup = ['undo', 'redo', ...($editsHtml ? ['sourceCode'] : []), 'customBlocks', 'embed', 'mergeTags'];

        if ($consentEnabled) {
            array_splice($embedGroup, array_search('embed', $embedGroup, true) + 1, 0, 'consentIframe');
        }

        $component
            ->plugins($plugins)
            ->customBlocks([
                ButtonGroupBlock::class,
                NavigationCardGroupBlock::class,
            ])
            // The merge-tag picker (labels from Shortcodes::mergeTags());
            // values resolve tenant-aware on render via Shortcodes.
            ->mergeTags(Shortcodes::mergeTags())
            ->toolbarButtons([
                ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'linkPicker'],
                ['h2', 'h3', 'alignStart', 'alignCenter', 'alignEnd'],
                ['blockquote', 'codeBlock', 'bulletList', 'orderedList'],
                // One upload route, not two: the Mediathek modal already
                // uploads, and does it better — with a folder, alt text and
                // a conversion. `attachFiles` would be a second, poorer one.
                $mediaLibraryEnabled ? ['table', 'mediaLibrary'] : ['table', 'attachFiles'],
                $embedGroup,
            ])
            // Drag-and-drop and paste, without the button. Filament derives
            // `hasFileAttachments()` from `attachFiles` being in the toolbar
            // and gates both gestures — plus saveUploadedFileAttachment()
            // itself — on it, so dropping the button alone would switch them
            // off. This sets the flag directly instead.
            //
            // Which also means it survives a field that declares its own
            // toolbar: `toolbarButtons()` clears every registered button
            // modification, and anything derived from the toolbar goes with
            // it. This is not.
            //
            // Null, not false, in the off case: null keeps Filament's own
            // default, which is the `attachFiles` button listed above.
            ->fileAttachments($mediaLibraryEnabled ?: null);
    }
}
