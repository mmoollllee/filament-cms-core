<?php

namespace Mmoollllee\Cms\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Mmoollllee\Cms\Support\Media\MediaLibrary;
use Mmoollllee\Cms\Support\Media\ReplacedMedia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the address of a library file that was replaced on to the current one
 * ({@see ReplacedMedia}). The web server delivers files that exist itself, so
 * only requests for missing ones get here.
 *
 * Global middleware rather than a route: an app usually has one on `/storage/…`
 * already (Laravel's for a disk with `serve`), and whatever is no replaced file
 * has to reach it, or the site's 404 page, unchanged.
 *
 * Temporary (302), as the file may be replaced again — and so that search
 * engines keep the address people link to.
 */
class RedirectReplacedMedia
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodCacheable() || ! MediaLibrary::enabled()) {
            return $next($request);
        }

        $url = ReplacedMedia::currentUrl(rawurldecode($request->getPathInfo()));

        if ($url === null) {
            return $next($request);
        }

        // Library URLs keep umlauts as they are; a header must not.
        return redirect()->to((string) preg_replace_callback(
            '/[^\x21-\x7E]+/',
            fn (array $match): string => rawurlencode($match[0]),
            $url,
        ));
    }
}
