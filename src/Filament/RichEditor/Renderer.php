<?php

namespace Mmoollllee\Cms\Filament\RichEditor;

use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\RichEditor\TipTapExtensions\CustomBlockExtension;
use Filament\Forms\Components\RichEditor\TipTapExtensions\DetailsContentExtension;
use Filament\Forms\Components\RichEditor\TipTapExtensions\DetailsExtension;
use Filament\Forms\Components\RichEditor\TipTapExtensions\DetailsSummaryExtension;
use Filament\Forms\Components\RichEditor\TipTapExtensions\ImageExtension;
use Filament\Forms\Components\RichEditor\TipTapExtensions\LeadExtension;
use Filament\Forms\Components\RichEditor\TipTapExtensions\MergeTagExtension;
use Filament\Forms\Components\RichEditor\TipTapExtensions\RawHtmlMergeTagExtension;
use Filament\Forms\Components\RichEditor\TipTapExtensions\RenderedCustomBlockExtension;
use Filament\Forms\Components\RichEditor\TipTapExtensions\SmallExtension;
use Illuminate\Support\Str;
use Mmoollllee\Cms\Support\Media\MediaLibrary;
use Mmoollllee\Cms\Tiptap\Marks\HtmlButton;
use Mmoollllee\Cms\Tiptap\Marks\HtmlSpan;
use Mmoollllee\Cms\Tiptap\Marks\LinkPicker;
use Mmoollllee\Cms\Tiptap\Nodes\HtmlDiv;
use Mmoollllee\FilamentConsentControl\Filament\ConsentIframePlugin;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Tiptap\Core\Extension;
use Tiptap\Extensions\TextAlign;
use Tiptap\Marks\Bold;
use Tiptap\Marks\Code;
use Tiptap\Marks\Highlight;
use Tiptap\Marks\Italic;
use Tiptap\Marks\Strike;
use Tiptap\Marks\Subscript;
use Tiptap\Marks\Superscript;
use Tiptap\Marks\Underline;
use Tiptap\Nodes\Blockquote;
use Tiptap\Nodes\BulletList;
use Tiptap\Nodes\CodeBlock;
use Tiptap\Nodes\Document;
use Tiptap\Nodes\HardBreak;
use Tiptap\Nodes\Heading;
use Tiptap\Nodes\HorizontalRule;
use Tiptap\Nodes\ListItem;
use Tiptap\Nodes\OrderedList;
use Tiptap\Nodes\Paragraph;
use Tiptap\Nodes\Table;
use Tiptap\Nodes\TableCell;
use Tiptap\Nodes\TableHeader;
use Tiptap\Nodes\TableRow;
use Tiptap\Nodes\Text;

class Renderer extends RichContentRenderer
{
    /**
     * @param  string|array<string, mixed>|null  $content
     */
    public function __construct(string|array|null $content = null)
    {
        parent::__construct($content);

        // Image nodes store a media-library item id in `data-id` and have their
        // src regenerated at render time, so the same provider has to be on
        // both ends: without it here the editor writes ids the frontend cannot
        // resolve, and every uploaded picture renders empty. `plugins()` merges,
        // so a caller's own plugins still apply.
        if (MediaLibrary::enabled()) {
            $this->plugins([MediaLibraryAttachmentPlugin::make()]);
        }

        // As in CmsRichEditor: a node the editor writes and the renderer does not
        // know disappears from the page.
        if (class_exists(ConsentIframePlugin::class)) {
            $this->plugins([ConsentIframePlugin::make()]);
        }
    }

    /**
     * Sanitized HTML, like Filament's own toHtml(): through the app's sanitizer
     * policy ({@see HtmlSanitizerConfig}, Filament's unless the app extends it),
     * plus the markup this renderer's own extensions write and Filament's policy
     * strips — links in every scheme the link mark keeps (`sms:` and `callto:`
     * too) with their `wire:navigate` ({@see LinkPicker}), editorial buttons with
     * their class and type ({@see HtmlButton}), and, with the consent package
     * installed, its blocked iframes ({@see ConsentIframeSanitizer}).
     *
     * HTML that application code renders stays as it is: registered custom blocks,
     * as in Filament, and — unlike Filament — registered merge-tag values, which
     * carry markup a sanitizer strips (the encrypted contact links' tokens, the
     * consent control's button). Content cannot pass for either: Filament turns
     * every rendered block and raw merge tag that arrives in the content back into
     * a plain node before it renders the registered ones, and node processors run
     * after that.
     */
    public function toHtml(): string
    {
        $trusted = [];

        $html = (clone $this)
            ->processNodesUsing(function (object &$node) use (&$trusted): void {
                if (! in_array($node->type, ['renderedCustomBlock', 'rawHtmlMergeTag'], true)) {
                    return;
                }

                // Plain text, which no sanitizer policy alters or drops.
                $placeholder = 'cms-trusted-html-'.Str::random(40);
                $trusted[$placeholder] = $node->html ?? '';
                $node->html = $placeholder;
            })
            ->toUnsafeHtml();

        $config = app(HtmlSanitizerConfig::class);
        $linkSchemes = [...$config->getAllowedLinkSchemes(), ...app(LinkPicker::class)->options['allowedProtocols']];

        $config = $config
            ->allowLinkSchemes(array_values(array_unique($linkSchemes)))
            ->allowAttribute('wire:navigate', 'a')
            ->allowElement('button', ['class', 'type']);

        if (class_exists(ConsentIframePlugin::class)) {
            $config = ConsentIframeSanitizer::allowIn($config);
        }

        return strtr((new HtmlSanitizer($config))->sanitize($html), $trusted);
    }

    /**
     * @return array<Extension>
     */
    public function getTipTapPhpExtensions(): array
    {
        return [
            app(Blockquote::class),
            app(Bold::class),
            app(BulletList::class),
            app(Code::class),
            app(CodeBlock::class),
            app(CustomBlockExtension::class),
            app(DetailsContentExtension::class),
            app(DetailsExtension::class),
            app(DetailsSummaryExtension::class),
            app(Document::class),
            app(HardBreak::class),
            app(Heading::class),
            app(Highlight::class),
            app(HorizontalRule::class),
            app(Italic::class),
            app(ImageExtension::class),
            app(LeadExtension::class),
            app(LinkPicker::class),
            app(ListItem::class),
            app(MergeTagExtension::class),
            app(RawHtmlMergeTagExtension::class),
            app(OrderedList::class),
            app(Paragraph::class),
            app(RenderedCustomBlockExtension::class),
            app(SmallExtension::class),
            app(Strike::class),
            app(Subscript::class),
            app(Superscript::class),
            app(Table::class),
            app(TableCell::class),
            app(TableHeader::class),
            app(TableRow::class),
            app(Text::class),
            app(TextAlign::class, [
                'options' => [
                    'types' => ['heading', 'paragraph'],
                    'alignments' => ['start', 'center', 'end', 'justify'],
                    'defaultAlignment' => 'start',
                ],
            ]),
            app(HtmlButton::class),
            app(HtmlDiv::class),
            app(HtmlSpan::class),
            app(Underline::class),
            ...array_reduce(
                $this->getPlugins(),
                fn (array $carry, RichContentPlugin $plugin): array => [
                    ...$carry,
                    ...$plugin->getTipTapPhpExtensions(),
                ],
                initial: [],
            ),
        ];
    }
}
