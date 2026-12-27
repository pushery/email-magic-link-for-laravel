<?php

declare(strict_types=1);

namespace EmailMagicLink\Http\Middleware;

use Closure;
use EmailMagicLink\Support\ReferrerPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a URL that carries a token out of the stored session.
 *
 * The confirmation page and the invitation page live at a URL whose path is the credential, and a link that was opened
 * and not used is still good. A session store can be a database table, so a copy of it would hand that link to whoever
 * reads it. Two writers put the URL into the session as the previous page: Laravel after every GET, and
 * {@see ReferrerPolicy::rememberTheWayBack()} before the package takes a posted form. So after the response the session
 * gets the previous page it had before the request.
 *
 * A third writer is a failed validation, which flashes the input of the request, the query of the URL with it. A form
 * that posts the token in a field puts that there as well, so both leave the flashed input, and the rest of it stays.
 *
 * A fourth is a middleware of the application that sends to the sign-in, as `auth.session` does after a changed
 * password: it notes the URL as `url.intended`, and a URL that holds the token or the signature leaves it.
 *
 * It runs directly inside the session middleware, so it sees the answer of the CSRF check and of a throttle as well.
 */
final class KeepsTokensOutOfTheSession
{
    /**
     * The request attribute holding the values of the `Sec-Purpose` header as the browser sent them, an empty list where
     * it sent none. It is there where this middleware set that header of the request.
     */
    public const string SEC_PURPOSE_OF_THE_BROWSER = 'email-magic-link.sec-purpose-of-the-browser';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! ReferrerPolicy::hidesTheAddress($request)) {
            return $next($request);
        }

        $previous = $request->session()->previousUrl();

        $response = $next($request);

        // Laravel notes the URL of a GET after this middleware has returned, and a prefetch is a GET it leaves out.
        // The header is set only now, so the page is built for the request as it arrived, also in an application that
        // refuses a prefetch. It is set over a value of the browser too: not every value means a prefetch, and Laravel
        // before 13.45 reads none with a parameter. SameOriginReferrer puts the browser's own back once the session is
        // stored.
        if ($request->isMethod('GET')) {
            $request->attributes->set(self::SEC_PURPOSE_OF_THE_BROWSER, $request->headers->all('Sec-Purpose'));
            $request->headers->set('Sec-Purpose', 'prefetch');
        }

        $secrets = $this->credentialOf($request);

        $this->restorePreviousUrl($request, $previous);
        $this->forgetTheCredentialInTheOldInput($request, $secrets);
        $this->forgetTheCredentialInTheIntendedUrl($request, $secrets);

        return $response;
    }

    /**
     * The token and the signature of this request.
     *
     * @return list<string> an empty one matches nothing
     */
    private function credentialOf(Request $request): array
    {
        $token = $request->route('token');
        $signature = $request->query('signature');

        return [
            is_string($token) ? $token : '',
            is_string($signature) ? $signature : '',
        ];
    }

    /** Takes the URL of this request out of the session, where the request or an earlier one put it there. */
    private function restorePreviousUrl(Request $request, ?string $previous): void
    {
        $session = $request->session();
        $url = $request->fullUrl();

        if ($session->previousUrl() !== $url) {
            return;
        }

        if ($previous === null || $previous === $url) {
            $session->forget('_previous.url');

            return;
        }

        $session->setPreviousUrl($previous);
    }

    /**
     * Takes the two parameters of the signature out of the flashed input, and every value that holds the token or the
     * signature. A field is told by its value, because the acceptance view is the application's and names its fields.
     *
     * @param  list<string>  $secrets
     */
    private function forgetTheCredentialInTheOldInput(Request $request, array $secrets): void
    {
        $session = $request->session();
        $input = $session->get('_old_input');

        if (! is_array($input)) {
            return;
        }

        unset($input['expires'], $input['signature']);

        $session->put('_old_input', $this->withoutValuesHolding($input, $secrets));
    }

    /**
     * Takes `url.intended` out of the session where it holds the token or the signature, and leaves every other one.
     *
     * @param  list<string>  $secrets
     */
    private function forgetTheCredentialInTheIntendedUrl(Request $request, array $secrets): void
    {
        $session = $request->session();
        $intended = $session->get('url.intended');

        if (is_string($intended) && Str::contains($intended, $secrets)) {
            $session->forget('url.intended');
        }
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @param  list<string>  $secrets  an empty one matches nothing
     * @return array<array-key, mixed>
     */
    private function withoutValuesHolding(array $input, array $secrets): array
    {
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $input[$key] = $this->withoutValuesHolding($value, $secrets);
            } elseif (is_string($value) && Str::contains($value, $secrets)) {
                unset($input[$key]);
            }
        }

        return $input;
    }
}
