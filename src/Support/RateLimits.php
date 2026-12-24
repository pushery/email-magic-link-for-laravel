<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

use EmailMagicLink\Contracts\TenantScope;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;

/**
 * Builds the named rate limiters for the package's throttled endpoints.
 *
 * The request endpoint is throttled per email and per IP; the consume endpoint
 * per IP and per token (keyed by the token hash, never the raw token); the
 * invitation display the same way as consume but out of its own budget.
 *
 * Every bucket prefix here is distinct (`eml:req:`, `eml:con:`, `eml:inv:`), and
 * that is the whole point of the third one: a shared prefix is a shared budget,
 * so viewing an invitation would spend the allowance accepting one needs -- and
 * behind one egress address, everyone else's too.
 *
 * A bucket of an address carries the scope of the request, as TenantScope names
 * it, so requests for an address in one tenant leave its budget in another alone.
 * A bucket of a source or of a token does not: both are the same in every scope.
 */
final readonly class RateLimits
{
    public function __construct(
        private MagicLinkConfig $config,
        private Container $app,
    ) {}

    /**
     * Register every limiter this package names, and do it again on demand.
     *
     * Public and repeatable on purpose. Laravel keeps named limiters inside the
     * RateLimiter singleton, which captured its cache repository at boot; an
     * application that binds a cache per tenant has to discard that singleton so
     * it is rebuilt against the current one, and the named limiters go with it.
     * The application re-registers its own afterwards and needs a way to
     * re-register the package's -- calling this is the whole repair.
     *
     * It is also the reason the pairing lives here rather than in the service
     * provider: a consumer copying three RateLimiter::for() lines by hand silently
     * loses a fourth limiter added later, and finds out as a 500 in production.
     *
     * The limiter is resolved from the container at call time, never through the
     * facade. The facade caches the first instance it resolved, so after the
     * `forgetInstance()` above it would register these limiters on the discarded
     * object -- while the throttle middleware, container-constructed, receives the
     * new and empty one, and every throttled route answers 500, unless the host also
     * clears the facade, which nothing tells it to do.
     */
    public function define(): void
    {
        $limiter = $this->app->make(RateLimiter::class);

        $limiter->for($this->config->requestLimiter(), fn (Request $http): array => $this->forRequest($http));
        $limiter->for($this->config->consumeLimiter(), fn (Request $http): array => $this->forConsume($http));
        $limiter->for($this->config->invitationViewLimiter(), fn (Request $http): array => $this->forInvitationView($http));
    }

    /**
     * @return list<Limit>
     */
    public function forRequest(Request $request): array
    {
        $limit = $this->config->requestLimit();
        $email = $request->input('email');
        $email = is_string($email) ? NormalizedEmail::mailbox($email) : '';

        return [
            // Both subjects are hashed here with the application key (KeyedDigest), and neither
            // is left to the framework. The framework's own hash is md5() of the limiter's name
            // and this key: a plain hash of a known prefix and the subject, which a version 4
            // address and a list of known mail addresses undo in minutes, and which Sentry and
            // Flare record with every cache access. A host that turned the framework's hashing
            // off with `ThrottleRequests::shouldHashKeys(false)` stores this key as it stands.
            //
            // The source is still counted as a source, an IPv6 address by its /64, which a host
            // can send from as a whole (ClientSource). The same source keeps the same bucket.
            Limit::perMinutes($limit['per_minutes'], $limit['max'])->by('eml:req:email:'.$this->addressInScope($email)),
            Limit::perMinutes($limit['per_minutes'], $limit['max'])->by('eml:req:ip:'.KeyedDigest::of(ClientSource::of($request->ip()))),
        ];
    }

    /**
     * @return list<Limit>
     */
    public function forConsume(Request $request): array
    {
        $limit = $this->config->consumeLimit();

        return [
            Limit::perMinutes($limit['per_minutes'], $limit['max'])->by('eml:con:ip:'.KeyedDigest::of(ClientSource::of($request->ip()))),
            Limit::perMinutes($limit['per_minutes'], $limit['max'])->by('eml:con:id:'.$this->discriminator($request)),
        ];
    }

    /**
     * The invitation display page. Same shape as consume, different budget.
     *
     * @return list<Limit>
     */
    public function forInvitationView(Request $request): array
    {
        $limit = $this->config->invitationViewLimit();

        return [
            Limit::perMinutes($limit['per_minutes'], $limit['max'])->by('eml:inv:ip:'.KeyedDigest::of(ClientSource::of($request->ip()))),
            Limit::perMinutes($limit['per_minutes'], $limit['max'])->by('eml:inv:id:'.$this->discriminator($request)),
        ];
    }

    /**
     * The token in the path decides the bucket; the submitted email is the fallback
     * only when there is no token, so a caller cannot pick a bucket by shortening the
     * token in the URL. Never the raw subject -- always its keyed hash, in both branches. The
     * normalization still decides the bucket; it happens before the hash rather than
     * instead of it.
     */
    private function discriminator(Request $request): string
    {
        $token = $request->route('token');

        if (is_string($token) && $token !== '') {
            return KeyedDigest::of($token);
        }

        $email = $request->input('email');

        return $this->addressInScope(is_string($email) ? NormalizedEmail::mailbox($email) : '');
    }

    /**
     * The keyed hash of a normalized address, with the keyed hash of the request's scope after it where it has one.
     * Without a scope the bucket is the one every release before TenantScope named.
     */
    private function addressInScope(string $address): string
    {
        $tenant = $this->app->make(TenantScope::class)->current();

        return $tenant === '' ? KeyedDigest::of($address) : KeyedDigest::of($address).':'.KeyedDigest::of($tenant);
    }
}
