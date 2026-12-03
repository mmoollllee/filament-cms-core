<?php

namespace Mmoollllee\Cms\Support\Content;

use Illuminate\Support\Facades\Route;
use Mmoollllee\Cms\Cms;
use Mmoollllee\Cms\Contracts\Tenant;
use Mmoollllee\Cms\Support\Tenancy\CurrentTenant;

/**
 * Builds absolute frontend URLs from content paths via the app's catch-all
 * `content.show` route — the single place that knows how a path becomes a URL.
 *
 * The URL is generated on the CURRENT host, which is what every caller wants:
 * the panel is domain-scoped per tenant (`tenantDomain('{tenant:primary_domain}')`),
 * so a link built while editing on acme.test points at that
 * site's frontend. A host app's own resolver ({@see Cms::resolveFrontendUrlUsing()})
 * is handed the tenant the path belongs to instead: the record's own where the
 * caller knows it, so a page listed, mapped or mailed outside its tenant's
 * request still links to its tenant's frontend.
 *
 * Returns null when the app registers no `content.show` route (headless installs,
 * package tests without the workbench frontend), so callers can hide their link
 * instead of crashing on route generation.
 */
class FrontendUrl
{
    /**
     * Absolute URL for a content path — '/' and '' are the homepage, a leading
     * slash is optional. A null path means "this record has no frontend page"
     * and yields null, so callers can hide their link instead of silently
     * pointing it at the homepage.
     *
     * @param  array<string, mixed>  $query  extra query parameters (e.g. preview mode)
     * @param  Tenant|null  $tenant  the tenant the path belongs to; the request's when not given
     */
    public static function forPath(?string $path, array $query = [], ?Tenant $tenant = null): ?string
    {
        if ($path === null) {
            return null;
        }

        // A host app maps paths to its own frontend ({@see Cms::resolveFrontendUrlUsing()}).
        if (($resolver = Cms::frontendUrlResolver()) !== null) {
            return $resolver('/'.ltrim($path, '/'), $query, $tenant ?? app(CurrentTenant::class)->get());
        }

        if (! Route::has('content.show')) {
            return null;
        }

        $path = ltrim($path, '/');

        // No array_filter/blank() here: it would also drop the legitimate path '0'.
        if ($path !== '') {
            $query['path'] = $path;
        }

        return route('content.show', $query);
    }
}
