<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use SensitiveParameter;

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
 * A repeat also needs the account to carry the address it carried at the sign-in, in any spelling of it. Giving an account
 * another address and ending its sessions shuts out the browser that held it, and a note that still answered would let
 * that browser in again. The note holds the address as a keyed hash and never as text.
 *
 * Kept in the cache rather than in the session: the first request replaces the session it arrived with, and the
 * second still carries the old one. The note stands in the store `state_store` names, or in the default store where it
 * names none.
 */
final readonly class CompletedSignIns
{
    /** How long a sign-in answers for a repeat of its form: long enough for a second click, and not for a later visit. */
    private const int REPEAT_WINDOW_SECONDS = 60;

    public function __construct(
        private CacheFactory $caches,
        private MagicLinkConfig $config,
    ) {}

    /**
     * Note that this session signed a person in with the credential, or accepted an invitation that signed nobody in,
     * for a minute from now. The note is returned, so it can be carried to the session signing in leaves.
     *
     * @return array{user: mixed, address: ?string, guard: string, remember: bool, until: int}
     */
    public function remember(Request $request, #[SensitiveParameter] string $credential, ?Authenticatable $user, string $guard, bool $remember): array
    {
        $note = [
            'user' => $user?->getAuthIdentifier(),
            'address' => $this->address($user),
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
     * @param  array{user: mixed, address: ?string, guard: string, remember: bool, until: int}  $note
     */
    public function carry(Request $request, #[SensitiveParameter] string $credential, array $note): void
    {
        if ($request->hasSession()) {
            $this->notes()->put($this->key($request, $credential), $note, Carbon::createFromTimestamp($note['until']));
        }
    }

    /**
     * The sign-in a refused request repeats, or null where it repeats none.
     *
     * @return array{user: mixed, address: ?string, guard: string, remember: bool, until: int}|null
     */
    public function repeated(Request $request, #[SensitiveParameter] string $credential): ?array
    {
        $note = $request->hasSession() ? $this->notes()->get($this->key($request, $credential)) : null;

        if (! is_array($note) || ! array_key_exists('user', $note) || ! is_string($note['guard'] ?? null) || ! is_bool($note['remember'] ?? null)
            || ! is_int($note['until'] ?? null)) {
            return null;
        }

        // An account without an address is noted as null, so the entry has to be there to say anything.
        if (! array_key_exists('address', $note) || (! is_string($note['address']) && $note['address'] !== null)) {
            return null;
        }

        return ['user' => $note['user'], 'address' => $note['address'], 'guard' => $note['guard'], 'remember' => $note['remember'], 'until' => $note['until']];
    }

    /**
     * Whether the account still carries the address it carried when the note was made. Having none both times counts as
     * the same, and having one only once does not.
     *
     * @param  array{user: mixed, address: ?string, guard: string, remember: bool, until: int}  $note
     */
    public function hasSameAddress(array $note, ?Authenticatable $user): bool
    {
        $then = $note['address'];
        $now = $this->address($user);

        return $then === null || $now === null ? $then === $now : hash_equals($then, $now);
    }

    /** The address of the account as a note holds it: one keyed hash for every spelling of it, or null for none. */
    private function address(?Authenticatable $user): ?string
    {
        $email = $user instanceof Authenticatable ? AccountAddress::of($user) : null;

        return $email === null ? null : KeyedDigest::of(NormalizedEmail::mailbox($email));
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
