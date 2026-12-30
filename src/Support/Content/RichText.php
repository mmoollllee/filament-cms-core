<?php

namespace Mmoollllee\Cms\Support\Content;

use Mmoollllee\Cms\Filament\RichEditor\Blocks\ButtonGroupBlock;
use Mmoollllee\Cms\Filament\RichEditor\Blocks\NavigationCardGroupBlock;
use Mmoollllee\Cms\Filament\RichEditor\Renderer;
use Mmoollllee\Cms\Support\Shortcodes;
use Mmoollllee\Cms\Support\SpamprotectHtml;

/**
 * Frontend helper for rendering RichEditor content with custom blocks.
 *
 * Uses Filament's RichContentRenderer (via our Renderer subclass) for both
 * HTML strings and TipTap JSON. HtmlDiv/HtmlSpan extensions in the Renderer
 * ensure arbitrary div/span elements survive the roundtrip.
 *
 * Usage in Blade — the one path editorial HTML may take to a page:
 *   {!! \Mmoollllee\Cms\Support\Content\RichText::render($content) !!}
 *
 * @see Renderer
 */
class RichText
{
    /** What {@see rendersAsWritten()} takes for text as the editor holds it. */
    protected const TAGS_RENDERED_AS_WRITTEN = ['p', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'a'];

    /**
     * Sanitized HTML for a stored value, whoever wrote it: a value holds whatever
     * a client sent, a hand-made Livewire update included.
     */
    public static function render(string|array|null $content): string
    {
        if (blank($content)) {
            return '';
        }

        $html = Renderer::make($content)
            ->customBlocks([
                ButtonGroupBlock::class,
                NavigationCardGroupBlock::class,
            ])
            ->mergeTags(Shortcodes::mergeTagValues())
            ->toHtml();

        // Both write markup a sanitizer strips (inline SVG, spamprotect tokens),
        // so they come after it: shortcodes fill in the text only, never a tag,
        // and protectEmails() only swaps a mailto:/tel: anchor's address for an
        // encrypted token — the rest of the anchor passed the sanitizer, or a
        // registered block rendered it.
        $html = Shortcodes::render($html);

        return SpamprotectHtml::protectEmails($html);
    }

    /**
     * Whether a stored rich-text value holds nothing an editor could lose: null, an
     * empty string/array, or markup made only of empty paragraphs, line breaks,
     * whitespace and &nbsp; — what the editor leaves behind once its text is deleted.
     *
     * Deliberately conservative, because the answer decides whether a form may HIDE
     * the field, and a hidden field is not dehydrated: its value disappears on the
     * next save. Anything else — an image, an embed, a custom block, a bare <div> —
     * counts as content, even without a single character of text.
     */
    public static function isBlank(string|array|null $content): bool
    {
        $html = static::editorHtml($content);

        if (blank($html)) {
            return true;
        }

        // One character class for all whitespace (U+00A0 included — under /u `\s`
        // matches it too) and a possessive loop: every character can be consumed
        // exactly one way, so a paragraph that merely STARTS with a long run of
        // spaces fails fast instead of backtracking until PCRE gives up.
        $withoutEmptyParagraphs = preg_replace(
            '#<p(?:\s[^>]*)?>(?:[\s\x{00A0}]|&nbsp;|&\#160;|<br\s*/?>)*+</p>#iu',
            '',
            $html,
        );

        $rest = $withoutEmptyParagraphs === null
            ? null
            : preg_replace('#<br\s*/?>|&nbsp;|&\#160;|[\s\x{00A0}]++#iu', '', $withoutEmptyParagraphs);

        // A regex failure must never answer "blank" — the answer may hide a field.
        return $rest === '';
    }

    /**
     * Whether the website shows a stored value as the editor holds it: text, headings, lists,
     * plain links and inline formatting, nothing else. Rendering changes the rest: it draws
     * custom blocks, fills in shortcodes and merge tags, protects addresses, resolves pictures
     * and keeps markup the editor has no button for. A text for which this is true can be read
     * back from the page it was rendered into; any other loses what it was made from.
     *
     * Errs on the side of "no": a text wrongly taken for changed is merely edited in its form.
     */
    public static function rendersAsWritten(string|array|null $content): bool
    {
        $html = static::editorHtml($content);

        if (blank($html)) {
            return true;
        }

        // Tokens that rendering replaces: shortcodes, merge tags and the addresses it protects.
        if (preg_match('/\[|\{\{|mailto:|tel:/i', $html) === 1) {
            return false;
        }

        // The alignment a text has anyway.
        $html = preg_replace('/\sstyle="text-align:\s*(?:start|left);?"/i', '', $html);

        if (($html === null) || (strip_tags($html, self::TAGS_RENDERED_AS_WRITTEN) !== $html)) {
            return false;
        }

        // No attribute but where a link leads: the editor's own nodes carry others, and so
        // does markup the editor has no button for.
        preg_match_all('/<([a-z][a-z0-9]*)([^>]*)>/i', $html, $tags, PREG_SET_ORDER);

        foreach ($tags as [, $tag, $attributes]) {
            $attributes = trim($attributes, " \t\n\r/");

            if ($attributes === '') {
                continue;
            }

            if (strtolower($tag) !== 'a') {
                return false;
            }

            preg_match_all('/([^\s=]+)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\']+))?/', $attributes, $names);

            if (array_diff(array_map(strtolower(...), $names[1]), ['href', 'target', 'rel']) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * EDITOR-faithful HTML for a stored value: TipTap JSON (e.g. seeded content)
     * is serialized WITHOUT rendering — custom blocks stay round-trippable
     * `<div data-type="customBlock" data-id data-config>` elements, merge tags and
     * shortcodes stay tokens. Strings pass through. Use wherever content is loaded
     * into the RichEditor / its HTML source tab (which require strings).
     */
    public static function editorHtml(string|array|null $content): ?string
    {
        if (blank($content)) {
            return null;
        }

        if (is_string($content)) {
            return $content;
        }

        return Renderer::make($content)->getEditor()->getHTML();
    }
}
