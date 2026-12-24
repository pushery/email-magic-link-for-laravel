<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

use Closure;
use Illuminate\Cache\NoLock;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use RuntimeException;

/**
 * Serializes issuing a credential for one subject, so supersession actually supersedes.
 *
 * Both stores keep at most one live credential of a kind per subject -- one open invitation per
 * address and guard, one live code per user and guard -- and each writes it in two statements,
 * in opposite orders:
 *
 * - The invitation store inserts first and then revokes everything below the new row's id, in
 *   one transaction. On InnoDB the second writer waits on the first writer's uncommitted index
 *   entry, with the plan MySQL picks for the revoke (measured on 8.0.36); a plan that read the
 *   other writer's row as well would deadlock instead. PostgreSQL gives no such wait. Under
 *   READ COMMITTED the second writer's UPDATE takes a snapshot that excludes the first writer's
 *   uncommitted INSERT, and there is no row to block on, so it supersedes nothing. Both
 *   transactions commit and the address is left holding two live invitations -- measured
 *   against PostgreSQL 18.
 * - The token store revokes first and then inserts, with no transaction around the two. Two
 *   code issues that interleave each revoke what they can see and then both insert, on every
 *   engine, so for codes this lock is the whole guarantee on MySQL as much as on PostgreSQL.
 *
 * A partial unique index would be the harder guarantee and it is PostgreSQL-only, so it cannot
 * be the package's answer for an engine set that includes MySQL. This lock is the
 * engine-neutral one.
 *
 * `Repository::withoutOverlapping()` does exactly this and is not used on purpose:
 * `Illuminate\Contracts\Cache\Factory::store()` returns the contract repository, which
 * declares twelve methods and not that one, so reaching it means typing against the concrete
 * class or the facade. It also probes nothing, and a store without locks would end in
 * `Error: Call to undefined method ...::lock()` instead of the message below.
 */
final class IssuanceLock
{
    private const string PREFIX = 'eml:issue:';

    /**
     * A wait budget that outranks the configured one, or null for the configured one.
     *
     * The only mutable state here, and the reason the class is not `readonly`.
     * withoutWaiting() sets it, restores it in a finally, and it therefore lives for exactly
     * one closure. Safe against the obvious objection because one process never runs this code
     * for two requests at once: under PHP-FPM each request is its own process, and an Octane
     * worker serves its requests one after another, with the finally restoring the override
     * before the next one begins.
     */
    private ?int $blockOverride = null;

    /**
     * @param  int  $blockSeconds  How long a competing writer queues before giving up.
     * @param  int  $holdSeconds  How long the lock is held -- the work budget. See run().
     * @param  string|null  $store  The cache store to lock in, or null for the default.
     */
    public function __construct(
        private readonly CacheFactory $cache,
        private readonly int $blockSeconds = 5,
        private readonly int $holdSeconds = 60,
        private readonly ?string $store = null,
    ) {}

    /**
     * Run $callback with the wait budget at zero: a competing writer gives up at once.
     *
     * This closes an enumeration channel; it is not about speed. The lock is taken only in
     * the known-user branch -- an unknown address never reaches the issuer -- so the time a
     * request spends waiting for it answers "does this account exist". Measured on the real
     * endpoint with a one-second budget: 827 ms for a known, contended address against 12 ms
     * for an unknown one, and five times that at the shipped default of five seconds. An
     * attacker need not wait for contention either: two simultaneous requests produce it.
     *
     * Dropping the wait is safe rather than merely cheaper, and the reason is the same one
     * the controller's catch already gives: the request holding the lock is the one sending
     * the credential, which is as true at t=0 as at t=5s. The waiting bought the response
     * nothing it did not already have.
     *
     * The programmatic issuers keep the configured budget on purpose. Their caller asked for
     * a credential and wants one, and no response shape of theirs depends on how long it
     * took, so there is nothing to leak.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return mixed what the callback returns, of whatever type the caller's callback gives
     *
     * @phpstan-return TReturn
     */
    public function withoutWaiting(Closure $callback): mixed
    {
        $previous = $this->blockOverride;
        $this->blockOverride = 0;

        try {
            return $callback();
        } finally {
            // Restored rather than set to null: a nested call must not widen the budget of
            // the one around it.
            $this->blockOverride = $previous;
        }
    }

    /**
     * The lock name for a subject.
     *
     * Public because a test has to be able to name the lock it holds. The subject is one value
     * for every row the lock covers: the id of the user, or the address of an invitation as
     * NormalizedEmail::mailbox() writes it, whichever spelling the row holds.
     *
     * @param  string  $tenant  The scope of the request, as TenantScope names it. Empty, the name
     *                          is the one every release before the contract computed.
     */
    public static function keyFor(string $scope, string $subject, string $guard, string $tenant = ''): string
    {
        // Keyed with the application key, because the subject is a mail address (KeyedDigest).
        $name = self::PREFIX.$scope.':'.KeyedDigest::of($subject.'|'.$guard);

        // The tenant as a digest of its own, so no tenant and subject pair spells another one.
        return $tenant === '' ? $name : $name.':'.KeyedDigest::of($tenant);
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @param  string  $tenant  The scope of the request, as TenantScope names it, for a subject that
     *                          is unique only within it, such as the id of an account
     * @return mixed what the callback returns, of whatever type the caller's callback gives
     *
     * @phpstan-return TReturn
     */
    public function run(string $scope, string $subject, string $guard, Closure $callback, string $tenant = ''): mixed
    {
        $lock = $this->lock(self::keyFor($scope, $subject, $guard, $tenant));

        // A LockTimeoutException propagates rather than being swallowed, and that is the
        // deliberate half. Falling through to an unserialized write is exactly the outcome this
        // exists to prevent. The caller decides what it means: the programmatic issuers let it
        // surface, because their caller asked for a credential and did not get one.
        //
        // SendMagicLinkController is the one caller that must not let it surface: the endpoint
        // answers identically for a known and an unknown address by design, and a 500 that can
        // only happen for an address that resolves is an enumeration oracle for anyone willing
        // to send two requests at once. It catches the exception.
        // Zero is a real budget rather than a disabled one: `Lock::block()` tests the
        // deadline before it sleeps, so a zero budget makes exactly one attempt and throws --
        // 0 ms against a held lock. If that order inverted upstream, a zero budget would cost
        // one sleep interval and reopen the timing channel.
        return $lock->block($this->blockOverride ?? $this->blockSeconds, $callback);
    }

    /**
     * Fail the way run() would for a store that cannot lock, without taking a lock.
     *
     * The request endpoint takes the lock only for an address that resolves, so without this
     * such a store fails only there: a 500 for a known address against the redirect an
     * unknown one gets. Asked before the lookup, the misconfiguration fails the same way for
     * every address.
     */
    public function assertUsable(): void
    {
        $this->lock(self::PREFIX.'usable');
    }

    /**
     * A lock of the configured store that can actually refuse, or an exception saying why
     * there is none.
     */
    private function lock(string $name): Lock
    {
        $store = $this->repository()->getStore();

        if (! $store instanceof LockProvider) {
            throw new RuntimeException(
                'The [email-magic-link] issuer needs a cache store that supports atomic locks; the configured store does not.',
            );
        }

        // The work budget and the wait budget are different numbers, and deriving one from
        // the other stops the lock from locking, silently. The critical section is a
        // database transaction; the wait is how long a competitor queues for it. With one
        // number for both, a transaction slower than the wait releases the lock under itself:
        // the key expires, a second writer's `SET .. EX .. NX` succeeds, and the first never
        // finds out, because release() is a compare-and-del whose 0 is discarded by
        // Lock::block()'s finally. Two live credentials, no log, no exception.
        //
        // With one number, the sensible tuning makes it worse: shortening the wait to fail fast
        // under load also shortens the TTL, over a transaction that gets no faster.
        $lock = $store->lock($name, max(1, $this->holdSeconds));

        // A lock that cannot say no is worse than no lock, because it reads as protection.
        // NullStore is a LockProvider -- the check above is exactly the condition it satisfies
        // -- and its NoLock::acquire() returns true every time: two acquires on one name are
        // both true. A host on CACHE_STORE=null would have no serialization at all and no way
        // to discover it, while this class promises never two live links for one person.
        if ($lock instanceof NoLock) {
            throw new RuntimeException(
                'The [email-magic-link] issuer needs a cache store whose locks actually exclude; '
                .'the configured store hands out a no-op lock (the `null` driver does this). '
                .'Point [email-magic-link.lock_store] at a real store.',
            );
        }

        return $lock;
    }

    private function repository(): Repository
    {
        return $this->cache->store($this->store);
    }
}
