<?php

declare(strict_types=1);

namespace EmailMagicLink\Lookups;

use EmailMagicLink\Contracts\UserLookup;
use EmailMagicLink\Support\AccountAddress;
use EmailMagicLink\Support\NormalizedEmail;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\QueryException;

/**
 * Resolves a user through the guard's configured user provider.
 *
 * Uses retrieveByCredentials so the lookup honors the application's provider
 * (Eloquent or database), model, and connection. It asks once for each way the address
 * can be written, which is one way for most of them. A miss asks as often as a hit, so
 * the request endpoint stays enumeration-resistant.
 */
final readonly class DefaultUserLookup implements UserLookup
{
    /** What PostgreSQL answers where the encoding of the database has no such letter, as an SQLSTATE. */
    private const array LETTERS_REFUSED_ON_POSTGRESQL = ['22P05', '22021'];

    /**
     * What MySQL and MariaDB answer where the character set of the column has no such letter: an illegal mix of
     * collations, and a conversion between two of them that is impossible.
     */
    private const array LETTERS_REFUSED_ON_MYSQL = [1267, 1270, 1271, 3988];

    public function __construct(
        private AuthManager $auth,
        private Repository $config,
    ) {}

    public function findByEmail(string $email, string $guard): ?Authenticatable
    {
        $provider = $this->config->get("auth.guards.{$guard}.provider");
        $provider = is_string($provider) && $provider !== '' ? $provider : null;

        $accounts = $this->auth->createUserProvider($provider);

        if (! $accounts instanceof UserProvider) {
            return null;
        }

        $found = [];
        $refused = null;

        foreach (NormalizedEmail::spellings($email) as $spelling) {
            try {
                $found[] = $accounts->retrieveByCredentials(['email' => $spelling]);
            } catch (QueryException $exception) {
                // A column whose character set cannot write the letters, `ascii` on MySQL for
                // one, ends the lookup in an error, and no account in it holds that spelling. Any
                // other error says nothing about the accounts, so it ends the lookup.
                if (! $this->refusesTheLetters($exception)) {
                    throw $exception;
                }

                $refused ??= $exception;
            }
        }

        // Nothing answered, so the error is the answer, as it is for an address with one spelling.
        if ($found === [] && $refused instanceof QueryException) {
            throw $refused;
        }

        // A database can take somebody else's address for this one, as a collation does that
        // leaves accents out. So the account that holds the address goes first, and of two the
        // one whose spelling was given. Where none holds it, AddressMatchingUserLookup refuses
        // whatever comes back.
        return array_find($found, static fn (?Authenticatable $user): bool => AccountAddress::isHeldBy($user, $email)) ?? $found[0] ?? null;
    }

    private function refusesTheLetters(QueryException $exception): bool
    {
        return in_array($exception->errorInfo[0] ?? null, self::LETTERS_REFUSED_ON_POSTGRESQL, true)
            || in_array($exception->errorInfo[1] ?? null, self::LETTERS_REFUSED_ON_MYSQL, true);
    }
}
