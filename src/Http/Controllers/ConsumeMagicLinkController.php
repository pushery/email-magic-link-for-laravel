<?php

declare(strict_types=1);

namespace EmailMagicLink\Http\Controllers;

use EmailMagicLink\Contracts\TokenStore;
use EmailMagicLink\Http\Controllers\Concerns\CompletesMagicLinkLogin;
use EmailMagicLink\Support\ClaimFailure;
use EmailMagicLink\Support\LinkSignature;
use EmailMagicLink\Support\ReferrerPolicy;
use Illuminate\Http\Request;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consumes a magic-link token — the only side-effecting step of the link flow.
 *
 * The token is verified and atomically claimed here; only this POST mutates
 * state. On success the swappable authenticator decides login versus 2FA.
 */
final class ConsumeMagicLinkController
{
    use CompletesMagicLinkLogin;

    public function __invoke(Request $request, #[SensitiveParameter] string $token, TokenStore $store): Response
    {
        // Where a refusal of the application's own goes back to.
        ReferrerPolicy::rememberTheWayBack($request);

        // The signature binds spending the token to the host the link was minted for, and
        // it is checked before the token is touched: a failed check spends nothing.
        $failure = LinkSignature::failure($request);

        if ($failure instanceof ClaimFailure) {
            return $this->failedConsumption($request, 'email-magic-link.request.form', $failure);
        }

        // Read as raw input, not through string(): that helper casts, and an array
        // value ("passphrase[]=a") was a 500 before the claim ran. Anything but a
        // non-empty string is "no passphrase", which the claim then refuses.
        $raw = $request->input('passphrase');
        $passphrase = is_string($raw) && $raw !== '' ? $raw : null;

        $result = $store->claimLink($token, $passphrase);
        if (! $result->succeeded()) {
            // The second request of a double click finds the link the first one spent.
            return $this->repeatedLogin($request, 'link|'.$token)
                ?? $this->failedConsumption($request, 'email-magic-link.request.form', $result->failure);
        }

        return $this->completeLogin($request, $result->token, 'email-magic-link.request.form', 'link|'.$token);
    }
}
