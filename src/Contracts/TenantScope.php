<?php

declare(strict_types=1);

namespace EmailMagicLink\Contracts;

/**
 * Names the scope of the current request, such as the tenant, for the counts and the locks the package keeps per
 * address or account.
 *
 * The resend counts, the per-address buckets of the rate limiters and the lock taken while a code is issued are
 * keyed by the address or the account a request names. Under one cache and one prefix every tenant shares them, so
 * requests for an address in one tenant use up its window in every other. The scope this answers goes into each of
 * those keys.
 *
 * Bind it where the scope partitions the accounts: every account belongs to one scope, and a request signs in to the
 * accounts of its own scope alone. Where one account signs in under several scopes, leave it unbound, so its counts
 * and its lock hold across all of them. A scope is any string, so an application that signs people in to a central
 * portal beside its tenants answers one for the portal as well, such as `portal:`, and the portal stays apart from a
 * tenant. The package asks at every call, never once while it builds a service, so the shared store holds every
 * scope apart under its keys, also in a worker or a test that changes the scope between two calls.
 *
 * The bundled answer is the empty string: every request in one scope, as without the contract. It is resolved once,
 * as a singleton, and asked at each request, so an implementation reads the scope when asked, from what the request
 * already holds, such as its host or a route parameter. The request endpoint asks before it knows whether the
 * address has an account, and a slow answer would show in its timing. A queued job or a command that issues a
 * code asks it too: there it answers the tenant the work runs for, as the tenancy layer sets it, so the code takes
 * the lock a request of that tenant takes.
 */
interface TenantScope
{
    /**
     * The scope of the current request, or the empty string where it belongs to none.
     */
    public function current(): string;
}
