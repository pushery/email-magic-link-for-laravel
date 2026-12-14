<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

/**
 * Builds the resend-guard keys the package uses for its own endpoints.
 *
 * Centralizing the key shape keeps the request endpoint (which arms the guard)
 * and the successful-login path (which resets it) in agreement, and applies the
 * same email normalization both use so a differently-cased address still maps to
 * the same guarded key.
 *
 * A request in a scope, as TenantScope names it, keys the address within that
 * scope, so the requests of one tenant leave the window of another alone.
 */
final class ResendKey
{
    public const string REQUEST_PREFIX = 'request:';

    /** The prefix of an address within a scope. It differs from REQUEST_PREFIX before its colon. */
    public const string SCOPED_REQUEST_PREFIX = 'request-in-scope:';

    public static function forRequest(string $email, string $tenant = ''): string
    {
        $address = NormalizedEmail::from($email);

        if ($tenant === '') {
            return self::REQUEST_PREFIX.$address;
        }

        // The length goes first, so no tenant and address pair spells another one.
        return self::SCOPED_REQUEST_PREFIX.strlen($tenant).':'.$tenant.':'.$address;
    }
}
