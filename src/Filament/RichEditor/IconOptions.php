<?php

namespace Mmoollllee\Cms\Filament\RichEditor;

use BladeUI\Icons\Exceptions\SvgNotFound;
use Mmoollllee\Cms\Cms;

/**
 * Shared icon options and SVG rendering for RichEditor buttons and links.
 *
 * Uses Blade Icons (blade-ui-kit/blade-icons) to resolve SVGs from
 * resources/icons/ via the `svg()` helper with prefix "icon". Apps offer
 * more icons of that set via {@see Cms::registerButtonIcons()}.
 */
final class IconOptions
{
    /**
     * CTA-relevant icon options for Select fields: the default arrows and
     * chevrons, then the icons the app registered.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_replace([
            'arrow-right' => '→ Arrow Right',
            'arrow-left' => '← Arrow Left',
            'chevron-down' => '↓ Chevron Down',
            'chevron-right' => '› Chevron Right',
            'chevron-left' => '‹ Chevron Left',
            'chevron-up' => '↑ Chevron Up',
        ], Cms::buttonIcons());
    }

    /**
     * Resolve an icon name to an inline SVG string via Blade Icons.
     *
     * Returns an empty string when the icon name is blank or not offered by
     * {@see options()}, so it can be safely concatenated into HTML. An icon the
     * app registered without its file in the set is reported and left out, so
     * the button still renders.
     */
    public static function svg(?string $icon, string $class = 'btn-icon'): string
    {
        if (blank($icon) || ! array_key_exists($icon, self::options())) {
            return '';
        }

        try {
            return svg("icon-{$icon}", $class)->toHtml();
        } catch (SvgNotFound $e) {
            report($e);

            return '';
        }
    }
}
