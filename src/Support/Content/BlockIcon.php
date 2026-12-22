<?php

namespace Mmoollllee\Cms\Support\Content;

use BladeUI\Icons\Exceptions\SvgNotFound;
use Mmoollllee\Cms\Cms;

/**
 * The icon a block carries ({@see Cms::registerBlockIcons()}), as the element
 * block views draw it: `<span class="block-icon" aria-hidden="true">` around the
 * SVG of the app's `icon` set. Decorative — the block's text says what it is.
 */
final class BlockIcon
{
    /**
     * The registered icons for a select: each label behind its icon, as HTML
     * (the select needs `allowHtml()`). The label is escaped; an icon whose file
     * is missing shows its label alone.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(Cms::blockIcons())
            ->map(function (string $label, string $name): string {
                try {
                    $svg = svg("icon-{$name}", '', ['style' => 'width: 1.25rem; height: 1.25rem; flex-shrink: 0'])->toHtml();
                } catch (SvgNotFound) {
                    $svg = '';
                }

                return '<span style="display: inline-flex; align-items: center; gap: 0.5rem">'.$svg.e($label).'</span>';
            })
            ->all();
    }

    /**
     * The bare SVG of a registered icon with the given class — what the builder
     * row shows in place of the block type's icon. Empty like {@see html()}.
     */
    public static function svg(?string $name, string $class = ''): string
    {
        if (blank($name) || ! array_key_exists($name, Cms::blockIcons())) {
            return '';
        }

        try {
            return svg("icon-{$name}", $class)->toHtml();
        } catch (SvgNotFound $e) {
            report($e);

            return '';
        }
    }

    /**
     * Empty when the block has no icon or one that is no longer registered; an
     * icon registered without its file is reported and left out, so the block
     * still renders.
     */
    public static function html(?string $name): string
    {
        if (blank($name) || ! array_key_exists($name, Cms::blockIcons())) {
            return '';
        }

        $svg = self::svg($name);

        return $svg === '' ? '' : '<span class="block-icon" aria-hidden="true">'.$svg.'</span>';
    }
}
