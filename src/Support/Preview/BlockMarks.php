<?php

namespace Mmoollllee\Cms\Support\Preview;

use Mmoollllee\Cms\Support\Content\Blocks\fragment\FragmentBlock;

/**
 * Tells a block on the website its place in the form that edits it, so a preview shown
 * beside that form can open the block a visitor of the preview clicks.
 *
 * Off unless a preview starts it for the record it renders. The place is a path through the
 * record's block list by position, such as `blocks.2.data.blocks.0`: the form keys
 * its items by ids of its own, in the same order. It goes on the block's root element as
 * {@see self::ATTRIBUTE}, which every block view prints with its `$attributes`.
 */
final class BlockMarks
{
    public const ATTRIBUTE = 'data-cms-block';

    private static ?object $record = null;

    private static string $root = '';

    /**
     * Marks the blocks of this record until {@see stop()}. `$root` is where the form keeps
     * the record's block list.
     */
    public static function start(object $record, string $root = 'blocks'): void
    {
        self::$record = $record;
        self::$root = $root;
    }

    public static function stop(): void
    {
        self::$record = null;
        self::$root = '';
    }

    /**
     * The place of the block at a position of the list rendered for `$content`, which holds
     * `$count` blocks. Null unless that is the marked record's own list: a fragment renders
     * its blocks for the page that embeds it, and a template may render a part of the list,
     * whose positions are not the form's.
     */
    public static function of(mixed $content, int $position, ?int $count = null): ?string
    {
        if ((self::$record === null) || ($content !== self::$record) || FragmentBlock::isRenderingAny()) {
            return null;
        }

        if (($count !== null) && ($count !== count((array) data_get(self::$record, self::$root)))) {
            return null;
        }

        return self::$root.'.'.$position;
    }

    /** The place of a block inside the block at `$parent`, such as a section's child. */
    public static function child(?string $parent, int $position, string $list = 'blocks'): ?string
    {
        return ($parent === null) ? null : "{$parent}.data.{$list}.{$position}";
    }
}
