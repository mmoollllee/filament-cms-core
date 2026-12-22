<?php

/*
 * A block may carry an icon the app registered (Cms::registerBlockIcons()),
 * picked in its "Block-Optionen": the icon of a card or a list entry. The text
 * block draws it above eyebrow and title, the builder row shows it in place of
 * the block type's icon, and an icon that is no longer registered leaves the
 * block without one.
 */

use BladeUI\Icons\Factory as IconFactory;
use Illuminate\Support\Facades\Blade;
use Mmoollllee\Cms\Cms;
use Mmoollllee\Cms\Filament\Support\BlockOptionBadges;
use Mmoollllee\Cms\Support\Content\Blocks\BaseBuilderBlock;

beforeEach(function () {
    // The workbench ships no icon sets: an app set (prefix `icon`) with a leaf.
    $icons = sys_get_temp_dir().'/cms-core-block-icons-'.getmypid();
    @mkdir($icons, 0777, true);
    file_put_contents($icons.'/leaf.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M5 19c8 0 14-6 14-14C11 5 5 11 5 19"/></svg>');
    app(IconFactory::class)->add('icon', ['path' => $icons, 'prefix' => 'icon']);
});

function renderedTextBlock(array $data): string
{
    return Blade::render('<x-block::text :data="$data" />', ['data' => ['title' => 'Naturheilkunde', 'content' => '<p>Wo sie passt.</p>', ...$data]]);
}

it('draws the registered icon of a text block ahead of its title', function () {
    Cms::registerBlockIcons(['leaf' => 'Blatt']);

    expect(renderedTextBlock(['icon' => 'leaf']))
        ->toContain('has-block-icon')
        ->toMatch('~<span class="block-icon" aria-hidden="true"><svg[^>]*>.*</svg></span>.*Naturheilkunde~s');
});

it('draws no icon for a block without one or with one no longer registered', function (array $data) {
    Cms::registerBlockIcons(['leaf' => 'Blatt']);

    expect(renderedTextBlock($data))->not->toContain('block-icon');
})->with([
    'none picked' => [[]],
    'not registered' => [['icon' => 'tooth']],
]);

it('shows the picked icon as the block\'s icon in its builder row, not as a badge', function () {
    Cms::registerBlockIcons(['leaf' => 'Blatt']);

    expect(Mmoollllee\Cms\Support\Content\BlockIcon::svg('leaf', 'fi-fo-builder-item-header-icon'))->toMatch('~^<svg[^>]*class="fi-fo-builder-item-header-icon"~')
        ->and(BlockOptionBadges::for(['icon' => 'leaf']))->toBe([]);
});

it('keeps the icon through a save, like the other block options', function () {
    $method = new ReflectionMethod(BaseBuilderBlock::class, 'optionHiddenFields');

    expect(array_map(fn ($field) => $field->getName(), $method->invoke(null)))->toContain('icon');
});

it('rejects icons given as a list instead of names and labels', function () {
    Cms::registerBlockIcons(['leaf']);
})->throws(InvalidArgumentException::class);

it('offers every registered icon with its picture in the select', function () {
    Cms::registerBlockIcons(['leaf' => 'Blatt & Zweig']);

    expect(Mmoollllee\Cms\Support\Content\BlockIcon::options()['leaf'])
        ->toMatch('~<svg[^>]*>.*</svg>Blatt &amp; Zweig</span>$~s');
});
