<?php

declare(strict_types=1);

namespace EmailMagicLink\Http\Controllers\Concerns;

use EmailMagicLink\Contracts\MagicLinkAuthenticator;
use EmailMagicLink\Contracts\ResendGuard;
use EmailMagicLink\Contracts\SignInEligibility;
use EmailMagicLink\Contracts\TenantScope;
use EmailMagicLink\Events\MagicLinkConsumptionFailed;
use EmailMagicLink\Events\MagicLinkVerified;
use EmailMagicLink\Models\MagicLinkToken;
use EmailMagicLink\Support\ClaimFailure;
use EmailMagicLink\Support\CompletedSignIns;
use EmailMagicLink\Support\GuardSelection;
use EmailMagicLink\Support\MagicLinkConfig;
use EmailMagicLink\Support\ResendKey;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared post-verification flow for the consume endpoints.
 *
 * The verified user is loaded through the same guard provider that issued the
 * token, the observability event is fired, and the swappable authenticator
 * decides what happens next (log in, or hand off to a second factor).
 */
trait CompletesMagicLinkLogin
{
    use RejectsGenerically;

    protected function completeLogin(Request $request, MagicLinkToken $token, string $failureRoute, #[SensitiveParameter] string $credential): Response
    {
        // The guard was validated when the token was issued; re-checked here so an
        // operator who removes a guard from the allowlist closes the door for links
        // already in flight too, and so a credential issued for one guard opens no
        // session on a request the guard resolver gives another. The row is spent
        // either way, which is the fail-closed direction.
        if (! app(GuardSelection::class)->admits($request, $token->guard)) {
            return $this->failedConsumption($request, $failureRoute, ClaimFailure::NotFound);
        }

        $user = $this->resolveUser($token);

        if ($user === null) {
            return $this->failedConsumption($request, $failureRoute, ClaimFailure::NotFound);
        }

        // The half of the eligibility gate that only this path can close. Issuance is
        // gated by EligibleUserLookup, but a link handed out a minute before the
        // account was refused is a credential that already left the building, and
        // nothing looks the address up on the way back -- redemption resolves the user
        // from the token's id. The row is spent either way, which is the fail-closed
        // direction, same as the guard check above.
        //
        // Deliberately before the cooldown reset and the verified event. Announcing a
        // verification that yields no session would have hosts acting on a sign-in that
        // did not happen, and clearing the cooldown is observable: the next request for
        // this address would skip a throttle it is otherwise subject to, which is the
        // difference an enumerating caller is looking for.
        if (! app(SignInEligibility::class)->allows($user, $token->guard)) {
            return $this->failedConsumption($request, $failureRoute, ClaimFailure::Ineligible);
        }

        // A verified token proves the address reached its owner, so clear the
        // resend cooldown for it — covers both the direct and the two-factor
        // handoff path, which both flow through here after the atomic claim.
        $this->resetResendCooldown($user);

        event(new MagicLinkVerified($user, $request));

        // The person's choice counts only where the host offers it: with the switch off, a
        // "remember" field a client sends anyway changes nothing. The two-factor handoff
        // carries the same value on to Fortify as `login.remember`.
        $remember = app(MagicLinkConfig::class)->rememberEnabled() && $request->boolean('remember');

        // Noted under the session the request arrived with, which signing in is about to replace, so the second request
        // of a double click is answered as this one rather than with the refusal of a spent credential.
        $signIns = app(CompletedSignIns::class);
        $note = $signIns->remember($request, $credential, $user, $token->guard, $remember);

        // Noted once more after signing in, with a remember token signing in may have set, and under the session it
        // leaves, which a second click carries once the answer to the first arrived.
        return $signIns->carryThrough($request, $credential, $note, $user,
            static fn (): Response => app(MagicLinkAuthenticator::class)->authenticate($request, $user, $token->guard, $remember));
    }

    /**
     * Sign the person in again where a refused request repeats a sign-in this session made a moment ago.
     *
     * The second request of a double click carries the session the first one replaced, and a second click after the
     * answer to the first arrived carries the session the first one left; both carry the credential the first one
     * spent. Either is answered as the first was, through the same authenticator, so a second factor is still asked
     * for. The account is read again: it has to have the address, password and remember token it had then, with no
     * revocation of its sign-ins since, and its eligibility is asked again. A request that repeats no such sign-in gets
     * null.
     */
    protected function repeatedLogin(Request $request, #[SensitiveParameter] string $credential): ?Response
    {
        $signIns = app(CompletedSignIns::class);
        $note = $signIns->repeated($request, $credential);

        if ($note === null) {
            return null;
        }

        $user = app(AuthManager::class)
            ->createUserProvider(app(MagicLinkConfig::class)->providerForGuard($note['guard']))
            ?->retrieveById($note['user']);

        if (! $user instanceof Authenticatable || ! $signIns->stillHoldsFor($note, $user)
            || ! app(SignInEligibility::class)->allows($user, $note['guard'])) {
            return null;
        }

        // Signing in again replaces the session as well, and the next click carries the one it leaves, within the same minute.
        return $signIns->carryThrough($request, $credential, $note, $user,
            static fn (): Response => app(MagicLinkAuthenticator::class)->authenticate($request, $user, $note['guard'], $note['remember']));
    }

    protected function resolveUser(MagicLinkToken $token): ?Authenticatable
    {
        return app(AuthManager::class)
            ->createUserProvider(app(MagicLinkConfig::class)->providerForGuard($token->guard))
            ?->retrieveById($token->user_id);
    }

    /**
     * Clear the resend cooldown keyed on the verified user's current email.
     *
     * The token stores only a user id (never the address it was issued to, by
     * design), so this resets by the user's present email. In the ordinary case
     * that is the address the cooldown was armed on; if the user changed it
     * between requesting and verifying, the old key ages out on its own —
     * a harmless miss, never an error, and it clears no one else's state. The
     * key carries the scope of this request, as the request endpoint's did.
     */
    protected function resetResendCooldown(Authenticatable $user): void
    {
        $email = data_get($user, 'email');

        if (is_string($email) && $email !== '') {
            app(ResendGuard::class)->reset(ResendKey::forRequest($email, app(TenantScope::class)->current()));
        }
    }

    protected function failedConsumption(Request $request, string $failureRoute, ClaimFailure $reason): Response
    {
        event(new MagicLinkConsumptionFailed($reason, $request));

        // The response itself lives in RejectsGenerically, shared with the invitation
        // flow. Two copies of "refuse without saying why" is one copy too many: the
        // moment they can drift, the difference between them is the answer.
        return $this->genericRejection($request, (string) __('email-magic-link::messages.consume_failed'), $failureRoute);
    }
}
