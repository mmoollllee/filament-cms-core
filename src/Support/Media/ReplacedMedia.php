<?php

namespace Mmoollllee\Cms\Support\Media;

use Mmoollllee\Cms\Http\Middleware\RedirectReplacedMedia;
use Mmoollllee\Cms\Support\Media\References\MediaReferenceScanner;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Keeps every address a library item ever had leading to its current file.
 *
 * Replacing a file — the editor in the Mediathek, a video conversion putting
 * its result in — creates a new media row with a directory of its own and
 * deletes the old one. Pages store item ids and do not notice; a link stored
 * as text (in rich text, a button, a redirect) or held outside the site
 * (a bookmark, a search result, a mail) names the old directory.
 *
 * So each media row remembers the files it took the place of, those they had
 * replaced included: media id => token and file name, in a custom property.
 * {@see RedirectReplacedMedia} sends their old addresses on to the current file,
 * and {@see MediaReferenceScanner} counts a link to one as a use of the item. The
 * record goes with the item; nothing has to clean it up.
 */
final class ReplacedMedia
{
    public const PROPERTY = 'cms_replaced';

    /**
     * Listener for the media model's `creating`: the item's files up to now
     * are still there, the library removes them once the new one is stored. A
     * copy that brings along what another item's file replaced forgets it.
     */
    public static function rememberPredecessors(Media $media): void
    {
        if (! MediaLibrary::isLibraryMedia($media)) {
            return;
        }

        $media->forgetCustomProperty(self::PROPERTY);

        // Under a path generator of the app's own the addresses look different.
        if (! PrivateMediaPaths::generatorRegistered()) {
            return;
        }

        $replaced = [];

        $predecessors = $media->newQuery()
            ->where('model_type', $media->model_type)
            ->where('model_id', $media->model_id)
            ->where('collection_name', $media->collection_name)
            ->get();

        foreach ($predecessors as $predecessor) {
            $replaced += self::of($predecessor);
            $replaced[(int) $predecessor->getKey()] = [
                'token' => PrivateMediaPaths::token($predecessor),
                'file' => (string) $predecessor->file_name,
            ];
        }

        if ($replaced !== []) {
            $media->setCustomProperty(self::PROPERTY, $replaced);
        }
    }

    /**
     * The items replaced files belonged to.
     *
     * @param  array<int, int>  $mediaIds
     * @return array<int, int> replaced media id => item id
     */
    public static function itemIds(array $mediaIds): array
    {
        if ($mediaIds === []) {
            return [];
        }

        $wanted = array_fill_keys($mediaIds, true);
        $itemIds = [];

        $successors = self::mediaModel()::query()
            ->where('model_type', MediaLibrary::ITEM_MORPH_ALIAS)
            ->whereNotNull('custom_properties->'.self::PROPERTY)
            ->lazyById(500);

        foreach ($successors as $media) {
            foreach (array_keys(array_intersect_key(self::of($media), $wanted)) as $mediaId) {
                $itemIds[$mediaId] = (int) $media->model_id;
            }
        }

        return $itemIds;
    }

    /**
     * Where the address of a replaced file leads now, or null when it is none.
     *
     * @param  string  $path  the decoded request path, e.g. `/storage/12-abc…/preisliste.pdf`
     */
    public static function currentUrl(string $path): ?string
    {
        // Asked on every request: the cheap question first.
        if (preg_match('#/\d+(?:-[A-Za-z0-9]+)?/#', $path) !== 1) {
            return null;
        }

        $base = MediaReferenceScanner::linkBase();

        if ($base === null
            || ! str_starts_with($path, $base)
            || preg_match('#^(\d+)(?:-([A-Za-z0-9]+))?/(.+)$#s', substr($path, strlen($base)), $match, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }

        [, $mediaId, $token, $entry] = $match;

        $media = self::mediaModel()::query()
            ->where('model_type', MediaLibrary::ITEM_MORPH_ALIAS)
            ->whereNotNull('custom_properties->'.self::PROPERTY.'->'.(int) $mediaId)
            ->first();

        $replaced = $media === null ? null : (self::of($media)[(int) $mediaId] ?? null);

        // The exact address only: whoever counts up ids must not be handed the
        // private directory of the current file.
        if ($replaced === null || $replaced['token'] !== $token || ! self::names($entry, $replaced['file'])) {
            return null;
        }

        return MediaUrlResolver::url((int) $media->model_id, self::conversion($entry, $replaced['file']));
    }

    /** Whether the rest of an address, after the directory, names the file or one of its derivatives. */
    private static function names(string $entry, string $file): bool
    {
        return $entry === $file || self::conversion($entry, $file) !== null;
    }

    /**
     * The conversion a derivative's address names: `conversions/{name}-thumb.webp`
     * or, for a srcset candidate, `responsive-images/{name}___responsive_800_600.webp`.
     */
    private static function conversion(string $entry, string $file): ?string
    {
        $name = preg_quote(pathinfo($file, PATHINFO_FILENAME), '#');

        return preg_match("#^(?:conversions/{$name}-([\w-]+)|responsive-images/{$name}___([\w-]+)_\d+_\d+)\.\w+$#u", $entry, $match) === 1
            ? end($match)
            : null;
    }

    /**
     * @return array<int, array{token: string|null, file: string}> media id => what its address was made of
     */
    private static function of(Media $media): array
    {
        $replaced = $media->getCustomProperty(self::PROPERTY);

        return is_array($replaced) ? $replaced : [];
    }

    /** @return class-string<Media> */
    private static function mediaModel(): string
    {
        return config('media-library.media_model') ?: Media::class;
    }
}
