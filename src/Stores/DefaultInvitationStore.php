<?php

declare(strict_types=1);

namespace EmailMagicLink\Stores;

use Carbon\CarbonInterface;
use EmailMagicLink\Contracts\InvitationStore;
use EmailMagicLink\Models\Invitation;
use EmailMagicLink\Support\ClaimFailure;
use EmailMagicLink\Support\InvitationClaimResult;
use EmailMagicLink\Support\IssuanceLock;
use EmailMagicLink\Support\IssuedInvitationToken;
use EmailMagicLink\Support\MagicLinkConfig;
use EmailMagicLink\Support\NormalizedEmail;
use EmailMagicLink\Support\PurgeChunkIsolation;
use EmailMagicLink\Support\TokenHasher;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Support\Carbon;
use RuntimeException;
use SensitiveParameter;

/**
 * Eloquent-backed invitation store.
 */
final readonly class DefaultInvitationStore implements FindsAcceptedInvitations, InvitationStore
{
    /**
     * How the purge claims its chunk. `skip locked` is the load-bearing half: it makes the
     * purge the one statement in this package that never waits on a row lock, and a
     * statement that never waits cannot be one end of a deadlock cycle.
     *
     * Duplicated in the sibling store rather than shared, and pinned against it by
     * a test -- which also pins the `skip locked` itself, because a shared
     * field would prevent the two from drifting apart without ever proving the value is
     * the right one. SQLite compiles this to nothing (`compileLock` returns an empty
     * string there), so the suites that run on it are unaffected.
     */
    private const string CLAIM_CHUNK_LOCK = 'for update skip locked';

    public function __construct(
        private MagicLinkConfig $config,
        private TokenHasher $hasher,
        private IssuanceLock $lock,
    ) {}

    public function issue(string $email, string $guard, ?array $context = null, ?string $invitedBy = null, ?int $ttl = null, ?string $scope = null): IssuedInvitationToken
    {
        $normalized = $this->normalize($email);

        // Serialized per address and guard, on the one value every spelling of the
        // address has, so two spellings of one mailbox cannot slip past each
        // other. See IssuanceLock for why the statement order below is not enough on its
        // own. The scope stays out of the lock's key, and so does the request's TenantScope:
        // two scopes of one address then take turns for one transaction, and the revoke below
        // never meets a writer it was not already serialized with.
        return $this->lock->run('invite', NormalizedEmail::mailbox($email), $guard, fn (): IssuedInvitationToken => $this->connection()->transaction(function () use ($email, $normalized, $guard, $context, $invitedBy, $ttl, $scope): IssuedInvitationToken {
            $now = Carbon::now();
            $plaintext = $this->generateToken();

            $record = Invitation::resolve();
            $record->email = $normalized;
            $record->guard = $guard;
            $record->scope = $scope;
            $record->token_hash = $this->hasher->hash($plaintext);
            $record->context = $context;
            $record->invited_by = $invitedBy;
            $record->expires_at = $now->copy()->addSeconds($ttl !== null && $ttl > 0 ? $ttl : $this->config->invitationTtl());
            $record->accepted_at = null;
            $record->revoked_at = null;
            $record->save();

            // Insert first, then revoke everything below this row's id. On InnoDB the second
            // writer then waits on the first writer's uncommitted index entry, and the first
            // never reads the second's: measured on MySQL 8.0.36 with 5,000 invitations, the
            // revoke runs as an intersection of the (email, guard) index with the primary-key
            // range below the new id. That is a property of the plan rather than of the
            // statement; a plan that filtered on the id instead would make each writer wait on
            // the other, which InnoDB ends as a deadlock. On PostgreSQL the order is not
            // sufficient on its own -- the update's snapshot excludes an uncommitted INSERT
            // and has nothing to wait on. The lock around this transaction is what holds on
            // both engines.
            //
            // Revoking first and inserting after is the obvious order and the wrong one --
            // two concurrent invites would each revoke what they saw and then both insert,
            // leaving two live links for one address -- the race this ordering exists to
            // prevent.
            //
            // Already accepted rows are left alone: they are a record of something that
            // happened, not an open door. And only the rows of this scope go, an unscoped
            // invitation superseding the unscoped ones: one tenant re-inviting an address must
            // not withdraw the invitation another tenant sent it.
            $superseded = Invitation::model()::query()
                ->whereIn('email', NormalizedEmail::spellings($email))
                ->where('guard', $guard)
                ->where('id', '<', $record->id)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at');

            if ($scope === null) {
                $superseded->whereNull('scope');
            } else {
                $superseded->where('scope', $scope);
            }

            // The rows of another inbox are left out, and those of this one not named: a writer the
            // lock did not hold back can commit one between the read and the update, and that one
            // has to go as well.
            [, $ofAnotherInbox] = $this->byInbox($superseded, $email);
            $superseded->whereNotIn('id', $ofAnotherInbox)->update(['revoked_at' => $now]);

            return new IssuedInvitationToken($plaintext, $record);
        }));
    }

    public function peek(#[SensitiveParameter] string $token): InvitationClaimResult
    {
        $now = Carbon::now();
        $hash = $this->resolveHash($token);

        // Pinned to the write connection, like every other read of a row the previous
        // request may just have written: on a lagging replica the acceptance page
        // otherwise refuses a fresh, valid invitation.
        $live = Invitation::model()::query()
            ->useWritePdo()
            ->where('token_hash', $hash)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', $now)
            ->first();

        return $live instanceof Invitation
            ? InvitationClaimResult::success($live)
            : InvitationClaimResult::failed($this->classify($hash, $now));
    }

    public function accepted(#[SensitiveParameter] string $token): ?Invitation
    {
        // Pinned to the write connection like peek(): the acceptance that spent the token may be the
        // request right before this one.
        $accepted = Invitation::model()::query()
            ->useWritePdo()
            ->where('token_hash', $this->resolveHash($token))
            ->whereNotNull('accepted_at')
            ->first();

        return $accepted instanceof Invitation ? $accepted : null;
    }

    public function claim(#[SensitiveParameter] string $token): InvitationClaimResult
    {
        // The application's model can hide a row, by a soft delete or a tenant's global scope, and
        // the raw UPDATE passes every scope. A claim of a row the model does not show leaves the
        // transaction with this exception, which undoes the write. Inside a caller's transaction
        // that goes back to a savepoint, and what the caller wrote before stays.
        $hidden = new RuntimeException;

        try {
            return $this->connection()->transaction(function () use ($token, $hidden): InvitationClaimResult {
                $now = Carbon::now();
                $hash = $this->resolveHash($token);

                if (! $this->atomicClaim($hash, $now)) {
                    return InvitationClaimResult::failed($this->classify($hash, $now));
                }

                // The model is read after the update, and only for the caller the update let through:
                // the update decides who gets the invitation, and a read before it would cost every
                // acceptance one more query and decide nothing.
                $record = Invitation::model()::query()->where('token_hash', $hash)->first();

                return $record instanceof Invitation
                    ? InvitationClaimResult::success($record)
                    : throw $hidden;
            });
        } catch (RuntimeException $exception) {
            if ($exception !== $hidden) {
                throw $exception;
            }

            return InvitationClaimResult::failed(ClaimFailure::NotFound);
        }
    }

    public function revoke(string $email, string $guard, ?string $scope = null): int
    {
        $open = Invitation::model()::query()
            ->whereIn('email', NormalizedEmail::spellings($email))
            ->where('guard', $guard)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at');

        // Without a scope every scope's invitations go. Revoking closes something and opens
        // nothing, so the wide reading is the safe one, and it is what an operator closing an
        // address needs; a tenant names its own scope.
        if ($scope !== null) {
            $open->where('scope', $scope);
        }

        [$ofThisInbox] = $this->byInbox($open, $email);

        return $open->whereIn('id', $ofThisInbox)->update(['revoked_at' => Carbon::now()]);
    }

    public function purge(): int
    {
        $now = Carbon::now();
        $retainUntil = $now->copy()->subDays($this->config->invitationRetainAcceptedDays());

        $chunk = $this->config->pruneChunk();
        $deleted = 0;
        $isolation = PurgeChunkIsolation::for($this->connection());

        // Chunked for the same reason as the sign-in store's purge: bounded lock time.
        do {
            // At READ COMMITTED on MySQL, for the same reason as the sign-in store's purge: the
            // chunk's select must not lock the index gaps new invitations are written into.
            $isolation->beforeChunk();

            // Two statements rather than one, and the second word is what matters: the purge
            // claims its chunk with `for update skip locked`, so it never waits on a row
            // somebody else is holding. A statement that never waits cannot be one end of a
            // deadlock cycle, whatever order the other end takes its locks in.
            //
            // Ordering the chunk (`order by id`) does not help: it does not control the order
            // the row locks are acquired in. PostgreSQL compiles a limited DELETE to
            // `where ctid in (<subquery>)`, and the outer node is free to re-order what the
            // subquery returns. On PostgreSQL 18, with two connections and two rows laid out
            // so ctid order is the reverse of id order, both forms end in `deadlock detected`.
            //
            // A row skipped here is not a row kept: it was locked by a transaction that is
            // about to commit, and the next run takes it. A purge is the one caller that can
            // always afford to come back later, which is exactly why it should be the one
            // that yields.
            //
            // The lock has to be held across both statements, hence the transaction. Taken in
            // autocommit the locks would drop the moment the select returned, and the delete
            // would be back to waiting on whatever moved in between.
            $removed = $this->connection()->transaction(function () use ($now, $retainUntil, $chunk): int {
                $ids = Invitation::model()::query()
                    ->select('id')
                    ->where(function (Builder $query) use ($now): void {
                        // Never accepted and past its lifetime: nothing to learn from it.
                        $query->where('expires_at', '<=', $now)
                            ->whereNull('accepted_at')
                            ->whereNull('revoked_at');
                    })
                    ->orWhere(function (Builder $query) use ($retainUntil): void {
                        // Settled rows carry the invited address in the clear, so they are kept
                        // only as long as the configured retention window -- an audit decision,
                        // which is why it is a config key rather than a constant.
                        $query->whereNotNull('accepted_at')->where('accepted_at', '<=', $retainUntil);
                    })
                    ->orWhere(function (Builder $query) use ($retainUntil): void {
                        $query->whereNotNull('revoked_at')->where('revoked_at', '<=', $retainUntil);
                    })
                    ->orderBy('id')
                    ->limit($chunk)
                    ->lock(self::CLAIM_CHUNK_LOCK)
                    ->pluck('id');

                if ($ids->isEmpty()) {
                    return 0;
                }

                Invitation::model()::query()->whereIn('id', $ids)->delete();

                return $ids->count();
            });

            $deleted += $removed;
        } while ($removed === $chunk);

        return $deleted;
    }

    /**
     * One conditional UPDATE. Every reason an invitation cannot be claimed is a
     * predicate here, so the check and the write cannot drift apart.
     *
     * Deliberately simpler than the sign-in claim next door: there is no use counter,
     * no CASE, and therefore no SET list whose evaluation order matters. That
     * subtlety exists over there because MySQL reads left to right within SET; here
     * there is nothing to read.
     */
    private function atomicClaim(string $hash, CarbonInterface $now): bool
    {
        $connection = $this->connection();

        // Same reason as the sign-in store: the prefix lives on the connection, not in a literal.
        $table = $connection->getQueryGrammar()->wrapTable(Invitation::resolve()->getTable());

        $sql = "update {$table} set accepted_at = ?, updated_at = ? "
            .'where token_hash = ? and accepted_at is null and revoked_at is null and expires_at > ?';
        $bindings = [$now, $now, $hash, $now];

        if ($connection->getDriverName() === 'pgsql') {
            // Explicit `false`: select() defaults to the read connection, and this is an
            // UPDATE. The caller holds a transaction, so it would resolve to the write PDO
            // anyway -- but stating it here keeps the safety a property of this statement
            // rather than of whoever calls it.
            //
            // Three details of this line look optional, and none of them is a simplification
            // waiting to happen:
            //
            //   `false`          inside the caller's transaction getReadPdo() already returns
            //                    the write PDO, so the argument changes nothing there; the
            //                    transaction is what pins the statement to the write
            //                    connection. The argument is the safety for a caller that does
            //                    not hold one.
            //   ' returning id'  for an UPDATE, select() answers with one result when a row
            //                    matched and none when none did, with or without the clause,
            //                    and those are the only two cases `!== []` distinguishes. The
            //                    clause states the intent and makes the row count trustworthy
            //                    rather than incidental.
            //   the driver test  Postgres would answer correctly through the update() branch
            //                    too, and SQLite has supported RETURNING since 3.35, so both
            //                    branches work on both drivers.
            return $connection->select($sql.' returning id', $bindings, false) !== [];
        }

        return $connection->update($sql, $bindings) === 1;
    }

    /**
     * Why a claim or a peek found nothing. Reuses the sign-in failure enum: an
     * invitation fails for the same three reasons a link does, plus revocation.
     */
    private function classify(string $hash, CarbonInterface $now): ClaimFailure
    {
        $lookup = Invitation::model()::query()->useWritePdo()->where('token_hash', $hash);

        // A row that reads as open although there was nothing to claim may be an old one. On MySQL the
        // first plain read of a transaction fixes what every later one sees, so after the search for a
        // hash under a retired key, or a read of the caller, the click that lost a race still finds the
        // row unaccepted. A shared lock reads the latest row. It is taken for such a row only: on MySQL a
        // locking read of a hash that is not there holds the gap a new invitation may be written into.
        return $this->reasonAgainst($lookup->first(), $now)
            ?? $this->reasonAgainst($lookup->sharedLock()->first(), $now)
            ?? ClaimFailure::NotFound;
    }

    /**
     * What stands against the row a lookup returned, or null where it reads as open.
     */
    private function reasonAgainst(?Invitation $record, CarbonInterface $now): ?ClaimFailure
    {
        if (! $record instanceof Invitation) {
            return ClaimFailure::NotFound;
        }

        if ($record->isAccepted()) {
            return ClaimFailure::AlreadyConsumed;
        }

        if ($record->isRevoked()) {
            return ClaimFailure::Revoked;
        }

        return $record->isExpired($now) ? ClaimFailure::Expired : null;
    }

    /**
     * The same normalization the request path applies, so an invitation issued for
     * "Alice@Example.com " is found by a lookup for "alice@example.com".
     */
    private function normalize(string $email): string
    {
        return NormalizedEmail::from($email);
    }

    /**
     * 256 bits, URL-safe, no padding -- the same shape as a sign-in link token.
     */
    private function generateToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /**
     * The hash a live row for this plaintext is actually stored under.
     *
     * With no retired keys this is hash() and costs nothing extra -- the common case, and
     * the one that must stay free. With retired keys present it asks once which candidate
     * exists, and everything downstream keeps working with a single hash: the atomic
     * claim, the classifier and the passphrase lookup are untouched.
     */
    private function resolveHash(#[SensitiveParameter] string $plaintext): string
    {
        $candidates = $this->hasher->candidates($plaintext);

        if (count($candidates) === 1) {
            return $candidates[0];
        }

        $stored = Invitation::model()::query()->useWritePdo()->whereIn('token_hash', $candidates)->value('token_hash');

        // Falling back to the current key keeps a miss a miss: the caller goes on to its
        // ordinary not-found path rather than branching on a second kind of nothing.
        return is_string($stored) ? $stored : $candidates[0];
    }

    private function connection(): Connection
    {
        return Invitation::resolve()->getConnection();
    }

    /**
     * The ids of the rows the database takes for the address: those of its inbox, and those of another one. A collation
     * that leaves accents out, MySQL's default among them, finds the row of `anna@bucher.de` for `anna@bücher.de`.
     *
     * The read takes locks. On MySQL an update waits for a row another request has inserted and not committed yet, and a
     * plain read passes over it: an invitation would then withdraw the row of another inbox, and a withdrawal would miss
     * one of its own. It takes the two columns alone and builds no model, because the one of an application can need more
     * than these two.
     *
     * @param  EloquentBuilder<Invitation>  $found
     * @return array{list<int|string>, list<int|string>}
     */
    private function byInbox(EloquentBuilder $found, string $email): array
    {
        $mailbox = NormalizedEmail::mailbox($email);
        $ofThisInbox = [];
        $ofAnotherInbox = [];

        foreach ($found->clone()->lockForUpdate()->toBase()->pluck('email', 'id') as $id => $address) {
            if (is_string($address) && NormalizedEmail::mailbox($address) === $mailbox) {
                $ofThisInbox[] = $id;
            } else {
                $ofAnotherInbox[] = $id;
            }
        }

        return [$ofThisInbox, $ofAnotherInbox];
    }
}
