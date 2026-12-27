<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

use EmailMagicLink\Http\Middleware\KeepsTokensOutOfTheSession;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * The referrer policy of a page of the package, by whether the address of the page carries a token.
 *
 * The confirmation page and the invitation page live at a URL whose path is the credential, and a link that was opened
 * and not used is still good. `no-referrer` keeps that URL on the page: no request the page makes names it, whichever
 * site receives the request, and the next page reads it neither in `document.referrer` nor in `navigation.entries()`.
 * The other pages carry no credential in their URL and answer with `same-origin`, which leaves the header in place for
 * the application, where `redirect()->back()` reads it.
 *
 * @internal
 */
final class ReferrerPolicy
{
    public const string HIDDEN = 'no-referrer';

    private const string OWN_SITE = 'same-origin';

    public static function for(Request $request): string
    {
        return self::hidesTheAddress($request) ? self::HIDDEN : self::OWN_SITE;
    }

    /**
     * Notes the address of a posted form as the page to go back to.
     *
     * `redirect()->back()` and a failed validation read the Referer header first, which a page that hides its address
     * sends to nobody, and then the last page of the session, which another tab may have replaced since. The form posts
     * to the address of its page, so that address is where both belong.
     *
     * The note holds for this request alone: {@see KeepsTokensOutOfTheSession} takes it
     * out of the session again once the response stands.
     */
    public static function rememberTheWayBack(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->setPreviousUrl($request->fullUrl());
        }
    }

    /** Whether the request reached a route with a token in its path. */
    public static function hidesTheAddress(Request $request): bool
    {
        $route = $request->route();

        return $route instanceof Route && $route->hasParameter('token');
    }
}
