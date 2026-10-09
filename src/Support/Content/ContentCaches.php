<?php

namespace Mmoollllee\Cms\Support\Content;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Mmoollllee\Cms\Support\CacheKeys;

/**
 * The engine's own frontend caches of a tenant's content — the path lookups
 * ContentResolver keeps for ever, the onepager sections and the sitemap — dropped
 * whenever a content row is saved or deleted (wired by CmsCoreServiceProvider).
 * The site layer drops what it derives from content on top (redirects, 404
 * suggestions).
 */
class ContentCaches
{
    public static function forgetFor(Model $content): void
    {
        $tenantId = $content->getAttribute('tenant_id');

        if ($tenantId === null) {
            return;
        }

        $path = $content->getAttribute('path');

        if (filled($path)) {
            Cache::forget(CacheKeys::content($tenantId, $path));
        }

        // A rename changes the `path` column; the OLD path's rememberForever cache (a cached
        // Content or a cached null) must be dropped too — otherwise the old URL keeps serving
        // stale content forever and never falls through to the redirect/404 pipeline.
        if ($content->wasChanged('path') && filled($content->getOriginal('path'))) {
            Cache::forget(CacheKeys::content($tenantId, $content->getOriginal('path')));
        }

        Cache::forget(CacheKeys::sections($tenantId));
        Cache::forget(CacheKeys::sitemap($tenantId));
    }
}
