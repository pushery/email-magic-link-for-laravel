<?php

declare(strict_types=1);

namespace EmailMagicLink\Http\Middleware;

use Closure;
use EmailMagicLink\Support\ReferrerPolicy;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the package's URLs out of the Referer header that other sites receive, and a URL that
 * carries a token out of every Referer header.
 *
 * The confirmation page and the invitation page live at a URL whose path is the credential, and
 * a page loads things: `ui.styles` may name a stylesheet on a CDN, and a host's layout or view
 * may link elsewhere. A browser sends the page's own URL along wherever its referrer policy
 * allows it, which `unsafe-url` does always and `no-referrer-when-downgrade` does on every HTTPS
 * request. The default, `strict-origin-when-cross-origin`, sends another site only the origin, but
 * the policy is the application's to change, and the next page of the application receives the
 * whole URL under it, where any script on that page reads it. {@see ReferrerPolicy} names the
 * policy of each page: `no-referrer` where the URL carries a token, and `same-origin` elsewhere. A
 * response the application gave `no-referrer` already keeps it.
 *
 * It wraps the session, so it also undoes the `Sec-Purpose` header that {@see KeepsTokensOutOfTheSession} sets for
 * the session alone: the header stands again as the browser sent it, before a middleware of the application outside
 * the routes reads the request again.
 */
final class SameOriginReferrer
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $sent = $request->attributes->get(KeepsTokensOutOfTheSession::SEC_PURPOSE_OF_THE_BROWSER);

        if (is_array($sent)) {
            $values = array_values(array_filter($sent, is_string(...)));

            if ($values === []) {
                $request->headers->remove('Sec-Purpose');
            } else {
                $request->headers->set('Sec-Purpose', $values);
            }
        }

        if ($response->headers->get('Referrer-Policy') !== ReferrerPolicy::HIDDEN) {
            $response->headers->set('Referrer-Policy', ReferrerPolicy::for($request));
        }

        return $response;
    }
}
