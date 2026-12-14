<?php

declare(strict_types=1);

namespace EmailMagicLink\Http\Controllers;

use EmailMagicLink\Contracts\InvitationStore;
use EmailMagicLink\Events\InvitationRejected;
use EmailMagicLink\Exceptions\InvitationsMisconfiguredException;
use EmailMagicLink\Http\Controllers\Concerns\RejectsGenerically;
use EmailMagicLink\Models\Invitation;
use EmailMagicLink\Stores\FindsAcceptedInvitations;
use EmailMagicLink\Support\AccountAddress;
use EmailMagicLink\Support\ClaimFailure;
use EmailMagicLink\Support\MagicLinkConfig;
use EmailMagicLink\Support\NormalizedEmail;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders the host's acceptance screen for a live invitation, and nothing at all
 * for a dead one.
 *
 * Inert by construction: this GET performs no claim, no write and no sign-in, so a
 * link-following scanner or a browser prefetch cannot burn the invitation before the
 * invited person ever sees it. Only the POST spends it.
 *
 * The order of the three steps is a structural guarantee rather than a convention. The
 * refusal happens before the host's view is rendered, so a dead invitation can never
 * reach a screen that asks for a password -- and it is a promise rather than consumer
 * discipline only because this package owns the GET.
 *
 * The route deliberately carries no `signed` middleware. That middleware answers an
 * expired signature with 403 and an unknown token with the generic page, and those two
 * answers are distinguishable. With a seven-day lifetime expiry is the ordinary case,
 * so the signature is checked here instead and a failure folded into the same refusal
 * as everything else.
 */
final readonly class ShowInvitationController
{
    use RejectsGenerically;

    public function __construct(
        private MagicLinkConfig $config,
        private Factory $views,
        private InvitationStore $store,
        private AuthManager $auth,
    ) {}

    public function __invoke(Request $request, #[SensitiveParameter] string $token): Response|View
    {
        // A tampered or expired signature is NotFound as far as the visitor is
        // concerned: telling those apart is telling them whether the token was ever real.
        if (! URL::hasValidSignature($request)) {
            return $this->refuse($request, ClaimFailure::NotFound);
        }

        $result = $this->store->peek($token);

        if (! $result->successful || ! $result->invitation instanceof Invitation) {
            return $this->onwardForTheInvitedPerson($token, $result->failure)
                ?? $this->refuse($request, $result->failure ?? ClaimFailure::NotFound);
        }

        // An invitation on a guard the operator has since closed is dead, and its screen
        // is never shown. Refused only: this GET stays inert, and the POST withdraws it.
        if (! in_array($result->invitation->guard, $this->config->allowedGuards(), true)) {
            return $this->refuse($request, ClaimFailure::Revoked);
        }

        $view = $this->config->invitationView();

        if ($view === null) {
            return $this->refuse($request, ClaimFailure::NotFound);
        }

        // The name is the host's, so only the view factory can say whether it resolves, and
        // only now: a host may register the namespace that holds it after this package boots.
        if (! $this->views->exists($view)) {
            throw InvitationsMisconfiguredException::viewNotFound($view);
        }

        return $this->views->make($view, [
            'token' => $token,
            // The URL this request arrived at, signature and all: the accept POST shares
            // this URI and re-checks that signature, so spending the invitation is bound
            // to the host it was minted for.
            'action' => $request->fullUrl(),
            'email' => $result->invitation->email,
            'context' => $result->invitation->context,
            'scope' => $result->invitation->scope,
            'expiresAt' => $result->invitation->expires_at,
        ]);
    }

    /**
     * The page an accepted invitation leads to, for the person it invited who opens its link again,
     * signed in under its guard. Only a session of that address gets it, so it tells nobody else
     * whether the link was ever real; everyone else gets null, and with it the refusal.
     */
    private function onwardForTheInvitedPerson(#[SensitiveParameter] string $token, ?ClaimFailure $failure): ?Response
    {
        if ($failure !== ClaimFailure::AlreadyConsumed || ! $this->store instanceof FindsAcceptedInvitations) {
            return null;
        }

        $invitation = $this->store->accepted($token);

        if (! $invitation instanceof Invitation || ! in_array($invitation->guard, $this->config->allowedGuards(), true)) {
            return null;
        }

        $user = $this->auth->guard($invitation->guard)->user();
        $address = $user instanceof Authenticatable ? AccountAddress::of($user) : null;

        return $address !== null && NormalizedEmail::from($address) === $invitation->email
            ? redirect()->to($this->config->invitationRedirectTo())
            : null;
    }

    private function refuse(Request $request, ClaimFailure $reason): Response
    {
        // The reason reaches the application through the event and stops there. It is
        // never in the response, never in the status code, and the caller passes it in
        // rather than the refusal looking it up again -- a second lookup would both cost
        // a query and be wrong for a bad signature, where there is nothing to look up.
        event(new InvitationRejected($reason, $request));

        return $this->genericRejection(
            $request,
            (string) __('email-magic-link::messages.invitation_failed'),
            'email-magic-link.request.form',
        );
    }
}
