<?php

namespace Mmoollllee\Cms\Filament\RichEditor;

use Mmoollllee\FilamentConsentControl\Extensions\ConsentIframe;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Lets the blocked iframe of {@see ConsentIframe} through a sanitizer policy that
 * drops iframes. `src` stays off the list: before the visitor agrees, nothing loads.
 *
 * The consent script turns both checked attributes into something that can run a
 * script, which the policy cannot know: it copies `data-src` into the iframe's
 * `src`, and writes `data-src-name` into the overlay as HTML.
 */
class ConsentIframeSanitizer implements AttributeSanitizerInterface
{
    public static function allowIn(HtmlSanitizerConfig $config): HtmlSanitizerConfig
    {
        $attributes = [
            'div' => ['data-consent', 'data-src-name'],
            'iframe' => ['class', 'data-consent', 'data-src', 'height', 'loading', 'style', 'width'],
        ];

        foreach ($attributes as $element => $names) {
            // allowElement() replaces the element's list, so what the app allows goes along.
            $allowed = array_keys($config->getAllowedElements()[$element] ?? []);
            $config = $config->allowElement($element, [...$allowed, ...$names]);
        }

        return $config->withAttributeSanitizer(new self);
    }

    /** @return list<string> */
    public function getSupportedElements(): array
    {
        return ['div', 'iframe'];
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        return ['data-src', 'data-src-name'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if ($attribute === 'data-src') {
            $isWebAddress = preg_match('~^(?:https?:)?//~i', $value) === 1;

            return $isWebAddress && $this->isHost((string) parse_url($value, PHP_URL_HOST)) ? $value : null;
        }

        return $this->isHost($value) ? $value : null;
    }

    private function isHost(string $value): bool
    {
        return preg_match('/^[\p{L}\p{M}\p{N}.:\[\]_-]+$/uD', $value) === 1;
    }
}
