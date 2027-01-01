<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use SensitiveParameter;
use Stringable;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The sign-ins a session made a moment ago, so a sign-in form sent twice reads as the sign-in it repeats.
 *
 * A double click sends a form twice. The first request spends the link, the code or the invitation and signs the
 * person in; the browser drops its answer for the second one, and the second request finds the credential spent.
 * A sign-in is noted under the session it was made from and the credential it spent, and a refused request that
 * carries the same session and the same credential within a minute is answered as the sign-in it repeats. Only the
 * browser that sent the first request holds that session, since signing in replaces it with a new one, so the note
 * opens nothing a person with the credential alone could not open with its first use.
 *
 * The note is carried to the session signing in leaves as well, because a second click after the answer to the first
 * arrived carries that one. Only the browser the person signed in with holds it. A carried note keeps the end of the
 * minute the first sign-in opened, so no repeat lengthens it.
 *
 * A repeat also needs the account to be as the note found it: the same address, in any spelling of it, the same
 * password, the same remember token and no revocation of its sign-ins since. Giving an account another address or
 * password and ending its sessions shuts out the browser that held it, and a note that still answered would let that
 * browser in again. A remember token is compared only where the note has one, because signing in sets one on an
 * account that has none. The note is written once more after signing in, so it has that token from then on. It holds
 * the address, the password hash and the token as keyed hashes and never as text.
 *
 * Kept in the cache rather than in the session: the first request replaces the session it arrived with, and the
 * second still carries the old one. The note stands in the store `state_store` names, or in the default store where it
 * names none, and so does the mark a revocation leaves.
 *
 * @phpstan-type Note array{user: mixed, address: ?string, password: ?string, rememberToken: ?string, revocation: ?string, guard: string, remember: bool, until: int}
 */
final readonly class CompletedSignIns
{
    /** How long a sign-in answers for a repeat of its form: long enough for a second click, and not for a later visit. */
    private const int REPEAT_WINDOW_SECONDS = 60;

    /** How long the mark of a revocation is kept: longer than a note lives, so no note it ends outlasts it. */
    private const int REVOCATION_SECONDS = 120;

    public function __construct(
        private CacheFactory $caches,
        private MagicLinkConfig $config,
    ) {}

    /**
     * Note that this session signed a person in with the credential, or accepted an invitation that signed nobody in,
     * for a minute from now. The note is returned, so it can be carried to the session signing in leaves.
     *
     * @return Note
     */
    public function remember(Request $request, #[SensitiveParameter] string $credential, ?Authenticatable $user, string $guard, bool $remember): array
    {
        $identifier = $user?->getAuthIdentifier();
        $note = [
            'user' => $identifier,
            ...$this->account($user),
            'revocation' => $user instanceof Authenticatable ? $this->revocation($guard, $identifier) : null,
            'guard' => $guard,
            'remember' => $remember,
            'until' => Carbon::now()->addSeconds(self::REPEAT_WINDOW_SECONDS)->getTimestamp(),
        ];

        $this->carry($request, $credential, $note);

        return $note;
    }

    /**
     * Note the sign-in under the session the request carries now, until the end of its minute. A note whose minute
     * has ended is noted nowhere.
     *
     * @param  Note  $note
     */
    public function carry(Request $request, #[SensitiveParameter] string $credential, array $note): void
    {
        if ($request->hasSession()) {
            $this->notes()->put($this->key($request, $credential), $note, Carbon::createFromTimestamp($note['until']));
        }
    }

    /**
     * Run $signIn, which signs the account of a note in, and write the note once more with the account as it is then,
     * under the session the request arrived with and under the one signing in leaves. Signing in can set a remember
     * token, which a note made before does not have. The end of the minute and the revocation stay those of the note.
     *
     * @param  Note  $note
     * @param  Closure(): Response  $signIn
     */
    public function carryThrough(Request $request, #[SensitiveParameter] string $credential, array $note, Authenticatable $user, Closure $signIn): Response
    {
        if (! $request->hasSession()) {
            return $signIn();
        }

        // Read before signing in, which replaces the session.
        $arrived = $this->key($request, $credential);
        $response = $signIn();
        $note = [...$note, ...$this->account($user)];

        $this->notes()->put($arrived, $note, Carbon::createFromTimestamp($note['until']));
        $this->carry($request, $credential, $note);

        return $response;
    }

    /**
     * The sign-in a refused request repeats, or null where it repeats none.
     *
     * @return Note|null
     */
    public function repeated(Request $request, #[SensitiveParameter] string $credential): ?array
    {
        $note = $request->hasSession() ? $this->notes()->get($this->key($request, $credential)) : null;

        if (! is_array($note) || ! array_key_exists('user', $note) || ! is_string($note['guard'] ?? null) || ! is_bool($note['remember'] ?? null)
            || ! is_int($note['until'] ?? null)) {
            return null;
        }

        // What an account has none of is noted as null, so each of these entries has to be there to say anything.
        $address = $this->textOrNull($note, 'address');
        $password = $this->textOrNull($note, 'password');
        $token = $this->textOrNull($note, 'rememberToken');
        $revocation = $this->textOrNull($note, 'revocation');

        if ($address === false || $password === false || $token === false || $revocation === false) {
            return null;
        }

        return ['user' => $note['user'], 'address' => $address, 'password' => $password, 'rememberToken' => $token, 'revocation' => $revocation, 'guard' => $note['guard'], 'remember' => $note['remember'], 'until' => $note['until']];
    }

    /**
     * Whether the note still holds for the account: it states the same address and password, the remember token the
     * note has, and its sign-ins were not revoked since. Having no address or no password both times counts as the
     * same, and having one only once does not. A note without a remember token compares none.
     *
     * @param  Note  $note
     */
    public function stillHoldsFor(array $note, Authenticatable $user): bool
    {
        $account = $this->account($user);
        $revocation = $this->revocation($note['guard'], $note['user']);

        return $this->same($note['address'], $account['address'])
            && $this->same($note['password'], $account['password'])
            && ($note['rememberToken'] === null || $this->same($note['rememberToken'], $account['rememberToken']))
            && ($revocation === null || $revocation === $note['revocation']);
    }

    /**
     * End the notes of the sign-ins to the account on the guard, so a sign-in form sent again repeats none of them.
     * The value of the mark is random rather than a time, because a sign-in and a revocation can fall into the same
     * second.
     */
    public function revoke(Authenticatable $user, string $guard): void
    {
        $this->notes()->put($this->revocationKey($guard, $user->getAuthIdentifier()), Str::random(32), self::REVOCATION_SECONDS);
    }

    /**
     * What a note holds about the account: its address, password and remember token, each as a keyed hash, or null for
     * none.
     *
     * @return array{address: ?string, password: ?string, rememberToken: ?string}
     */
    private function account(?Authenticatable $user): array
    {
        if (! $user instanceof Authenticatable) {
            return ['address' => null, 'password' => null, 'rememberToken' => null];
        }

        return [
            'address' => $this->address($user),
            'password' => $this->secretHash($user->getAuthPassword(...)),
            'rememberToken' => $this->secretHash($user->getRememberToken(...)),
        ];
    }

    /** The address of the account as a note holds it: one keyed hash for every spelling of it, or null for none. */
    private function address(Authenticatable $user): ?string
    {
        $email = AccountAddress::of($user);

        return $email === null ? null : KeyedDigest::of(NormalizedEmail::mailbox($email));
    }

    /**
     * A secret of the account as a note holds it: a keyed hash, or null where it states none. Whatever the model's
     * method throws counts as stating none, so reading it never fails a sign-in: a model loaded without the column
     * under strict mode throws, a generic user built without the attribute raises a warning that Laravel turns into an
     * exception, a method that promises a text throws a type error where the column is null, and one may refuse the
     * call because the application knows no passwords.
     *
     * @param  Closure(): mixed  $read
     */
    private function secretHash(Closure $read): ?string
    {
        try {
            $secret = $read();
        } catch (Throwable) {
            return null;
        }

        return is_string($secret) && $secret !== '' ? KeyedDigest::of($secret) : null;
    }

    /** Whether two entries of a note are the same, where none both times counts as the same. */
    private function same(?string $then, ?string $now): bool
    {
        return $then === null || $now === null ? $then === $now : hash_equals($then, $now);
    }

    /**
     * An entry of a cached value that holds a text or null, or false where it holds anything else or is not there.
     *
     * @param  array<array-key, mixed>  $note
     */
    private function textOrNull(array $note, string $entry): string|false|null
    {
        $value = array_key_exists($entry, $note) ? $note[$entry] : false;

        return is_string($value) || $value === null ? $value : false;
    }

    /**
     * The mark of the revocation kept for the account on the guard, or null for none.
     *
     * @param  mixed  $identifier  the auth identifier of the account, of the type its model states it in
     */
    private function revocation(string $guard, mixed $identifier): ?string
    {
        $mark = $this->notes()->get($this->revocationKey($guard, $identifier));

        return is_string($mark) ? $mark : null;
    }

    /**
     * The cache key of the mark of an account on a guard, hashed so the cache holds no identifier.
     *
     * @param  mixed  $identifier  the auth identifier of the account, of the type its model states it in
     */
    private function revocationKey(string $guard, mixed $identifier): string
    {
        $name = is_scalar($identifier) || $identifier instanceof Stringable ? (string) $identifier : '';

        return 'email-magic-link:sign-ins-revoked:'.KeyedDigest::of($guard.'|'.$name);
    }

    /** The cache store the notes stand in: the one `state_store` names, or the default store. */
    private function notes(): Cache
    {
        return $this->caches->store($this->config->stateStore());
    }

    /** The cache key of the session and the credential, hashed so the cache holds neither. */
    private function key(Request $request, #[SensitiveParameter] string $credential): string
    {
        return 'email-magic-link:sign-in:'.hash('sha256', $request->session()->getId().'|'.$credential);
    }
}
