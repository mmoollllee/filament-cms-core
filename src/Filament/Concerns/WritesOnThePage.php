<?php

namespace Mmoollllee\Cms\Filament\Concerns;

use Filament\Forms\Components\Field;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;
use Mmoollllee\Cms\Support\Content\RichText;

/**
 * Which fields of a page a split view may have written on the website itself. A split view
 * asks the page by this method's name (van-ons/filament-preview does); nothing else calls it.
 *
 * Text only, and rich text only where the website shows it as the editor holds it
 * ({@see RichText::rendersAsWritten()}): a text read back from the page would keep what
 * rendering made of it and lose what it was made from. Such a text is edited in its
 * block's window.
 */
trait WritesOnThePage
{
    /**
     * Fields whose value is no text of the page, by the last part of their name. A split view
     * marks the values it has written with characters nobody sees, which would break an
     * address, a template's name or a class.
     */
    protected const NOT_WRITTEN_ON_THE_PAGE = [
        'slug', '*url', '*path', '*link', '*href', '*email', '*phone', '*alt', '*icon', '*_json', '*_id',
        'meta_*', 'seo_*', 'og_*', 'template', 'class', 'classes',
    ];

    public function isInlineEditable(Field $field): bool
    {
        if ($field->isDisabled()) {
            return false;
        }

        if ($field instanceof RichEditor) {
            return RichText::rendersAsWritten($field->getState());
        }

        $isText = ($field instanceof Textarea)
            || (($field instanceof TextInput) && ($field->getType() === 'text') && (! $field->isNumeric()));

        return $isText && (! Str::is(static::NOT_WRITTEN_ON_THE_PAGE, Str::afterLast($field->getName(), '.')));
    }
}
