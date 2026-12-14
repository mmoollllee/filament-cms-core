<?php

namespace Mmoollllee\Cms\Support;

use Closure;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMProcessingInstruction;
use DOMXPath;
use Illuminate\Support\Str;
use Mmoollllee\Cms\Support\Analytics\Umami;
use Mmoollllee\Filami\Filami;
use yannkuesthardt\SpamProtect\Services\Encrypt;

/**
 * Hides the address of editorial `mailto:`/`tel:` anchors from scrapers: the
 * href becomes `#`, and the address travels encrypted in
 * `data-spamprotect-token` — the token the package's `<x-encrypt-email>` and
 * `<x-encrypt-phone>` carry, which its script decrypts and opens on click.
 *
 * The anchor is protected in place and keeps everything else: class, rel and
 * its other attributes, and its content — a button's icon, a label's markup.
 * Rebuilt from nothing but address and label, a phone button in a button
 * group turned into a bare text link. Where the address would still show, it
 * is written as numeric character references, as the package's components do:
 * a link text that is the address itself, and an attribute that names it (a
 * tooltip, an aria-label). Links protected before — a contact shortcode's —
 * keep their encoded text through the parse. `wire:navigate` is dropped: on an
 * `href="#"` it makes Livewire navigate to the page's own fragment.
 *
 * SECURITY: nothing taken from the document goes through Blade. Blade COMPILES
 * its template, and `e()` escapes `<>"'&` but leaves `{{ }}`, `{!! !!}` and
 * `@php` untouched — a label like `{{ phpversion() }}` concatenated into a
 * template would execute, and labels reach us from any tenant editor via the
 * link picker or the block's HTML source tab: a straight path from editorial
 * content to RCE. Setting attributes on the parsed node compiles nothing.
 */
class SpamprotectHtml
{
    /**
     * Tells libxml the document is UTF-8. Its HTML parser keeps the hint as a
     * node before the fragment's root, which is never written out.
     */
    protected const ENCODING_HINT = '<?xml encoding="utf-8" ?>';

    /**
     * Marks the element the fragment is parsed into. Without implied
     * <html>/<body>, libxml drops text at the top level of a fragment — the
     * words around a link that has no paragraph of its own.
     */
    protected const ROOT_ATTRIBUTE = 'data-spamprotect-root';

    /** Fewer digits in an attribute are no phone number to hide. */
    protected const MIN_PHONE_DIGITS = 5;

    public static function protectEmails(string $html): string
    {
        if ($html === '' || ! Str::contains($html, ['mailto:', 'tel:'], ignoreCase: true)) {
            return $html;
        }

        // Constant for the whole document; resolving them per anchor meant an
        // Umami::installed() probe plus two config reads for every link. Closures
        // rather than `Filami::phoneEvent(...)`: creating that callable loads the
        // class, before umamiEvent() can tell that filami is not installed.
        $phoneEvent = self::umamiEvent(fn (): string => Filami::phoneEvent());
        $emailEvent = self::umamiEvent(fn (): string => Filami::emailEvent());

        libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML(
            self::ENCODING_HINT.'<div '.self::ROOT_ATTRIBUTE.'>'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        $xpath = new DOMXPath($dom);

        /** @var array<string, string> $encoded placeholder => text as numeric character references */
        $encoded = [];

        foreach ($dom->getElementsByTagName('a') as $a) {
            $href = trim($a->getAttribute('href'));

            if (self::isTel($href)) {
                $event = $phoneEvent;
                $forms = self::phoneForms(rawurldecode(substr($href, 4)));
                $showsAddress = in_array(self::phoneDigits(self::visibleText($xpath, $a)), $forms, true);
                $namesAddress = fn (string $value): bool => self::containsPhoneNumber($value, $forms);
            } elseif (self::isMailto($href)) {
                $event = $emailEvent;
                $address = Str::lower(Str::before(rawurldecode(substr($href, 7)), '?'));
                $showsAddress = $address !== '' && Str::lower(trim(self::visibleText($xpath, $a))) === $address;
                $namesAddress = fn (string $value): bool => $address !== '' && Str::contains($value, $address, ignoreCase: true);
            } elseif ($a->hasAttribute('data-spamprotect-token')) {
                // Protected before — a contact shortcode's <x-encrypt-*> writes
                // its address as character references, which the parse decoded.
                self::encodeLinkText($xpath, $a, $encoded);

                continue;
            } else {
                continue;
            }

            if ($showsAddress) {
                self::encodeLinkText($xpath, $a, $encoded);
            }

            self::protectAttributes($a, $namesAddress, $encoded);

            // What the package's components encrypt for an address is its
            // mailto:/tel: href. Only attributes and text change, so the live
            // node list stays as it is while it is walked.
            $a->setAttribute('href', '#');
            $a->setAttribute('data-spamprotect-token', Encrypt::aesEncrypt(Encrypt::getEncryptionKey(), $href));

            if ($event !== null) {
                $a->setAttribute('data-filami-event', $event);
            }
        }

        $out = self::fragmentHtml($dom);
        libxml_clear_errors();

        return strtr($out, $encoded);
    }

    /**
     * The fragment as it came in: the root's content, plus whatever a stray
     * closing tag pushed out of it. The encoding hint stays behind.
     */
    protected static function fragmentHtml(DOMDocument $dom): string
    {
        $html = '';

        foreach ($dom->childNodes as $node) {
            if (self::isEncodingHint($node)) {
                continue;
            }

            if ($node instanceof DOMElement && $node->hasAttribute(self::ROOT_ATTRIBUTE)) {
                foreach ($node->childNodes as $child) {
                    $html .= $dom->saveHTML($child);
                }

                continue;
            }

            $html .= $dom->saveHTML($node);
        }

        return $html;
    }

    /**
     * The hint as the HTML parser keeps it — a comment in current libxml, a
     * processing instruction in older ones.
     */
    protected static function isEncodingHint(DOMNode $node): bool
    {
        return $node instanceof DOMProcessingInstruction
            || ($node instanceof DOMComment && $node->data === trim(self::ENCODING_HINT, '<>'));
    }

    /**
     * The text a visitor reads in the link. An icon's `<title>` or `<desc>`
     * is the icon's, not the link's.
     */
    protected static function visibleText(DOMXPath $xpath, DOMElement $a): string
    {
        $text = '';

        foreach ($xpath->query('.//text()[not(ancestor::svg)]', $a) as $node) {
            $text .= $node->data;
        }

        return $text;
    }

    /**
     * The digits a phone number is written with: "+49 (0)731 12 34" gives
     * 497311234, and an international 0049 reads like +49.
     */
    protected static function phoneDigits(string $value): string
    {
        $digits = (string) preg_replace('/\D/u', '', str_replace('(0)', '', $value));

        return Str::startsWith($digits, '00') ? substr($digits, 2) : $digits;
    }

    /**
     * The digit forms a number is written in: as given, and for an
     * international number also with the trunk prefix 0 in place of its
     * country code (+49 731 1234 as 0731 1234), whatever the code's length.
     *
     * @return array<int, string>
     */
    protected static function phoneForms(string $number): array
    {
        $digits = self::phoneDigits($number);

        if ($digits === '') {
            return [];
        }

        $forms = [$digits];

        if (Str::startsWith(ltrim($number), ['+', '00'])) {
            foreach ([1, 2, 3] as $countryCodeLength) {
                $forms[] = '0'.substr($digits, $countryCodeLength);
            }
        }

        return array_values(array_unique($forms));
    }

    /**
     * @param  array<int, string>  $forms
     */
    protected static function containsPhoneNumber(string $value, array $forms): bool
    {
        $digits = self::phoneDigits($value);

        foreach ($forms as $form) {
            if (strlen($form) >= self::MIN_PHONE_DIGITS && str_contains($digits, $form)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Writes the link's visible text as numeric character references. A DOM
     * text node cannot hold one — saveHTML() would escape its `&` — so every
     * text gets a placeholder here, swapped for the encoded text after
     * serialization. The link's elements, a button's icon, stay as they are.
     *
     * @param  array<string, string>  $encoded
     */
    protected static function encodeLinkText(DOMXPath $xpath, DOMElement $a, array &$encoded): void
    {
        foreach ($xpath->query('.//text()[not(ancestor::svg)]', $a) as $text) {
            if (trim($text->data) === '') {
                continue;
            }

            $text->data = self::placeholder($text->data, $encoded);
        }
    }

    /**
     * Encodes every attribute that names the address — a tooltip, an
     * aria-label — the way the text is encoded, so it still reads the same.
     * `wire:navigate` goes: on `href="#"`, Livewire would treat the click as a
     * visit to the page's own fragment and scroll to the top while the dialer
     * or mail client opens.
     *
     * @param  Closure(string): bool  $namesAddress
     * @param  array<string, string>  $encoded
     */
    protected static function protectAttributes(DOMElement $a, Closure $namesAddress, array &$encoded): void
    {
        foreach (iterator_to_array($a->attributes) as $attribute) {
            $name = Str::lower($attribute->nodeName);

            if ($name === 'href') {
                continue;
            }

            if (Str::startsWith($name, 'wire:navigate')) {
                $a->removeAttribute($attribute->nodeName);

                continue;
            }

            if ($namesAddress($attribute->value)) {
                $a->setAttribute($attribute->nodeName, self::placeholder($attribute->value, $encoded));
            }
        }
    }

    /**
     * @param  array<string, string>  $encoded
     */
    protected static function placeholder(string $value, array &$encoded): string
    {
        $placeholder = 'spamprotect-'.bin2hex(random_bytes(8));
        $encoded[$placeholder] = mb_encode_numericentity($value, [0x0, 0x10FFFF, 0, 0xFFFFFF], 'UTF-8');

        return $placeholder;
    }

    /**
     * Event name for a protected link, or null to leave it unmeasured.
     *
     * These anchors render as `href="#"` with the address encrypted, so
     * filami's delegated listener cannot recognise them by href and reads this
     * attribute instead.
     *
     * NOT Umami's own `data-umami-event`: its tracker attaches a capture-phase
     * handler to those anchors which calls preventDefault() and then forces
     * location.href back to the element's own href. On an `href="#"` link that
     * races the spamprotect handler decrypting the address, and can clobber the
     * mailto:/tel: navigation the visitor actually clicked.
     *
     * Deliberately the NAME only: attaching the address as event data would
     * put it back into the markup in clear text and undo the whole point of
     * encrypting the link.
     */
    protected static function umamiEvent(callable $resolve): ?string
    {
        // filami owns the names and the switch — the CMS only decides that
        // these particular anchors carry one. A second copy of the resolution
        // here would let the two halves of the same funnel drift apart.
        return Umami::installed() && Filami::linkEventsEnabled() ? $resolve() : null;
    }

    /** URL schemes are case-insensitive: `Mailto:` opens the mail client too. */
    protected static function isMailto(string $href): bool
    {
        return Str::startsWith(Str::lower($href), 'mailto:');
    }

    protected static function isTel(string $href): bool
    {
        return Str::startsWith(Str::lower($href), 'tel:');
    }
}
