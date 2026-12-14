---
name: email-magic-link-for-laravel
description: >
  Install, configure, and apply the Email Magic Link for Laravel package in a Laravel
  application — passwordless sign-in by emailed magic link or one-time code, standalone
  or with a no-bypass Laravel Fortify two-factor handoff.
license: MIT
metadata:
  author: "PUSHERY"
---

# Email Magic Link for Laravel

Use this skill when a Laravel application installs or integrates the
`pushery/email-magic-link-for-laravel` package.

## Primary Goal

Apply the package's public API in the smallest correct way for the consuming
application. The smallest correct integration is usually one line: point the
application's "log in" link at a route the package already registered.

## Workflow

### 1. Install

```bash
composer require pushery/email-magic-link-for-laravel
php artisan email-magic-link:install
php artisan migrate
```

The service provider is registered through package discovery. The installer
publishes the config and prints the setup steps; the migration is loaded from the
package, so `migrate` creates the token table without publishing anything. Publish
it only to customize it.

After a later upgrade, ask what the published config does not know about yet:

```bash
php artisan email-magic-link:doctor
```

Publishing freezes the file at that version. The package still merges its own
defaults underneath, so nothing breaks — but a key the file never mentions is a
setting the operator cannot see or tune.

Requires PHP `^8.4` and Laravel `^13.0`. The emails are queued
(`ShouldQueue`), so a queue worker must be running or nothing is delivered.

### 2. Configure

Publish the configuration file:

```bash
php artisan vendor:publish --tag="email-magic-link-config"
```

The other publish tags:

| Tag | Publishes |
|---|---|
| `email-magic-link-views` | the views, to override them in the application |
| `email-magic-link-lang` | the translations, to override them in the application |
| `email-magic-link-migrations` | the migrations, in the steps below |
| `email-magic-link` | every group at once, the migrations included |

The migrations run from the package with `php artisan migrate`, and nothing has to be
published for that. To keep them in the application instead, call
`\EmailMagicLink\EmailMagicLinkServiceProvider::ignoreMigrations()` in the `register` method
of one of the application's service providers before the application's first
`php artisan migrate`, then publish and run them. Pass it `tablesExist: true`, as in
`ignoreMigrations(tablesExist: true)`: it tells the package that the tables exist, so a
scheduled purge keeps running, where a bare call means the application declined them and the
purge is not scheduled.

```bash
php artisan vendor:publish --tag="email-magic-link-migrations"
php artisan migrate
```

The package also stops loading its own migrations once `database/migrations` holds a
`*_create_magic_link_tokens_table.php`. A copy under another name, without the call, has
`php artisan migrate` create `magic_link_tokens` and `email_magic_link_invitations` a second
time, and it fails on the first that already exists. The `email-magic-link` tag publishes the
migrations with every other group, so the same holds for it.

Publish the migrations once. A migration a later release adds, which its release notes name,
is copied from `vendor/pushery/email-magic-link-for-laravel/database/migrations` into
`database/migrations`, renamed to start with today's date, and never by publishing the tag
again, which writes every migration a second time under a new date. Where
`php artisan migrate` has already run them from the package, copy the files from that
directory under their own names instead of publishing them, so the `migrations` table
recognizes them as run.

Every option in `config/email-magic-link.php` is documented inline. The keys that
decide the shape of the integration:

| Key | Effect |
|---|---|
| `mode` | `link`, `code`, or `both` — which credential the request form issues |
| `ttl` | Credential lifetime in seconds — **900**, and the only one of the three with a default |
| `link_ttl` / `code_ttl` | Per-channel override in seconds; `null` (the default) means fall back to `ttl` |
| `max_uses` | Bounded multi-use links; `1` is single-use |
| `guard` / `guards` | Which auth guard to sign in to; `guards` is an allowlist |
| `routes.*` | Prefix, middleware, and the post-login redirect |
| `remember.enabled` | Offer "Stay signed in" on the confirmation screen and the code form; off by default, and off means a posted `remember` field changes nothing. The cookie lasts 400 days unless the guard sets `remember`, in minutes, in `config/auth.php`. Each guard's user table needs the `remember_token` column, or a ticked sign-in fails after the link or code is spent |
| `api.enabled` | Adds the JSON contract for first-party SPA/mobile clients |
| `invalid_response.via` | What an expired or invalid link renders: `redirect`, `view`, `abort`, `json`, or your own `InvalidLinkResponder` class-string |
| `fortify.mode` | `auto` (bridge on when Fortify is installed), plus `respect_two_factor` |
| `prune.schedule` | Register the daily token purge in the scheduler. Off by default — see Housekeeping |
| `ui.script_nonce` | A `ScriptNonce` class supplying the CSP nonce for every tag the bundled screens emit (countdown script, inline stylesheet, WireKit's tags); `null` reads the `csp-nonce` container binding spatie/laravel-csp registers, then a global `csp_nonce()` |
| `invitations.enabled` | Turn on the invitation channel; needs `invitations.handler` and `invitations.view` — see Invitations |
| `prune.chunk` | Rows one purge `DELETE` removes (default 1000) |

The issuance lock, the resend guard's counters and the note of a sign-in made a moment ago are
state, not a cache: losing them before their time issues two live credentials for one address,
lets more mail through than the cooldown and the window allow, and answers the second request of
a double click as a spent credential. Point `lock_store`, `resend.store` and `state_store`
(`EMAIL_MAGIC_LINK_STATE_STORE`) at a cache store of their own that keeps its keys: a Redis
connection and database no other store uses, with `maxmemory-policy noeviction` and
`appendonly yes`, or a database store with a table of its own. Leave the default store to the
application's cache, because `cache:clear` and `optimize:clear`, which a deploy often runs, flush
it. Memcached does not qualify: without `-M` it evicts, and every restart empties it. A Redis
under `noeviction` that has filled up refuses every write instead.

### 3. Apply the package

**The default integration is a link, not code.** The package registers a complete
browser flow under the `web` middleware group:

| Method | URI | Route name |
|---|---|---|
| `GET` | `/magic-link` | `email-magic-link.request.form` |
| `POST` | `/magic-link` | `email-magic-link.request` |
| `GET` | `/magic-link/verify/{token}` | `email-magic-link.confirm` |
| `POST` | `/magic-link/verify/{token}` | `email-magic-link.consume` |
| `GET` | `/magic-link/code` | `email-magic-link.code.form` |
| `POST` | `/magic-link/code` | `email-magic-link.code.consume` |
| `GET` | `/magic-link/resend-countdown.js` | `email-magic-link.resend-countdown-script` |

The two routes that spend a token from a link are signed: the `POST` to
`email-magic-link.consume` and the `POST` to `email-magic-link.invitation.accept`. They share
their URI with the `GET` that leads to them, so the signature on the emailed link verifies the
`POST` too. The third route that spends a credential, the `POST` to
`email-magic-link.code.consume`, carries no signature: the code it checks is the secret.

A published view must render the `$action` it is handed rather than rebuilding it from the
route name — a bare `route('email-magic-link.consume', ...)` carries no signature and is
refused with 403.

```blade
<a href="{{ route('email-magic-link.request.form') }}">Sign in without a password</a>
```

That is the whole integration for most applications.

**Consumption is `POST`-only, on purpose.** The emailed link is a signed, inert
`GET` that only renders a confirmation page; the token is spent by the explicit
`POST` behind the "Sign in" button. This is what makes the link safe against
SafeLinks, Mimecast, Proofpoint and browser prefetch, which would otherwise burn a
single-use token before the person ever sees it. Do not "simplify" the flow by
consuming on `GET` — that removes the property the package exists for.

**Two-factor.** `fortify.mode` defaults to `auto`, so with Laravel Fortify
installed the bridge activates by itself: a user whose two-factor authentication is
enabled by Fortify's own verdict is handed to Fortify's own challenge
(`fortify.challenge_route`) in a not-yet-authenticated state. With Fortify's `confirm`
option on, as the config `fortify:install` publishes sets it, that means confirmed TOTP;
with it off, a stored secret alone counts. There is no path that signs such a user in
without the second factor.

**Issue a credential yourself** when it should travel over SMS, chat, or the
application's own transactional email instead of the bundled notification:

```php
use App\Models\User;
use EmailMagicLink\Facades\EmailMagicLink;

$user = User::query()->where('email', 'ada@example.com')->firstOrFail();

$link = EmailMagicLink::issueLink($user);              // signed URL, nothing sent
$link = EmailMagicLink::issueLink($user, maxUses: 3);  // bounded multi-use
$code = EmailMagicLink::issueCode($user);              // one-time code, nothing sent
```

`issueLink()` also takes `guard`, `passphrase` and `baseUrl`; `issueCode()` takes
`guard`. Both return a value object carrying the credential and its expiry.

`EmailMagicLink::revokeFor($user)` spends every open link and code a person holds on a
guard. Call it whenever an account's address changes, or a link sent to the old address keeps
signing in until it expires.

**Housekeeping.** Spent and expired tokens must be purged or the table grows
unbounded. Either let the package register the schedule:

```php
// config/email-magic-link.php
'prune' => ['schedule' => true, 'frequency' => 'daily'],
```

…or wire it yourself and leave the switch off:

```php
Schedule::command('email-magic-link:purge')->daily();
```

Do not do both — that is two scheduler entries for one job.

On a database, a file or a storage cache store the purge also deletes the package's expired
cache keys, the notes of past sign-ins and the resend counters of addresses that never signed in,
which such a store deletes only when a key is read again. It reads the default store, the store of
the rate limiter and the stores in `resend.store` and `state_store`, and in place of a failover
store the stores it writes to. Such a store without a scheduled purge keeps every one of those
entries.

## Examples

Sign in to a second guard, with codes instead of links, behind a custom prefix.
**`guard` is what the request signs in to** — `guards` only widens the allowlist:

```php
// config/email-magic-link.php
'mode' => 'code',
'guard' => 'admin',
'routes' => [
    'prefix' => 'admin/sign-in',
    'redirect_to' => '/admin',
],
```

Reach for `guards` only when one installation must serve several guards and the
request picks between them by submitting a `guard` field. An unlisted value falls
back to `guard` silently rather than erroring, so the endpoint never reveals which
guards exist:

```php
'guard' => 'web',
'guards' => ['admin'],   // a request may now ask for "admin" as well
```

Deliver a link over your own channel — mint it, send it yourself, skip the
package's request form and its notification entirely:

```php
use App\Mail\InvoiceReady;
use EmailMagicLink\Facades\EmailMagicLink;
use Illuminate\Support\Facades\Mail;

$sharedSecret = 'blue-harbor-42'; // a passphrase the recipient learned from you elsewhere

$link = EmailMagicLink::issueLink($user, maxUses: 3, passphrase: $sharedSecret);

Mail::to($user)->send(new InvoiceReady($link->url, $link->expiresInMinutes));
```

**What that link does is sign the user in, and only that.** `$link->url` points at
the package's confirmation page — an inert signed `GET` that spends nothing. The
token is consumed when the recipient submits that page, and they then land on
`routes.redirect_to`, exactly as they would coming through the request form. So:

- it is **not** a session-less channel — a consumed link authenticates a session;
- it does **not** redirect to a resource of your choosing — point `redirect_to` at
  the resource, or send the recipient onward once they arrive authenticated;
- a user with two-factor authentication passes Fortify's challenge first and arrives
  through Fortify's redirect instead: the intended URL, else Fortify's `home` path.

Deliver `$link->url` verbatim, and never prefetch it. If the mail or job that carries it is
queued, give that class `Illuminate\Contracts\Queue\ShouldBeEncrypted`, as the bundled
notification has: the URL is a working credential, and Laravel's default queue is a table in
the same database, `failed_jobs` included.

Swap the resolution of an email address to a user (multi-tenant lookups, soft
deletes, custom columns) by binding the contract:

```php
// config/email-magic-link.php
'user_lookup' => App\Auth\TenantUserLookup::class,
```

Whatever the lookup queries, the model has to answer to `email`: the package checks that
attribute against the submitted address and refuses the account otherwise, answering exactly as
for an unknown address, so no mail goes out. When the address lives in another column, add an
`email` accessor to the model that returns it.

The same pattern applies to `token_store`, `captcha`, `mail_identity` and `invalid_response.via`
— each takes the class-string of a published contract under
`EmailMagicLink\Contracts` and falls back to a bundled default.

`captcha_view` is the other half of `captcha`: the name of a Blade view of the application's
that renders the widget writing the token the guard verifies. Both bundled request forms include
it inside the `<form>`, before the submit button, so no form template has to be published for it.

`notification` is the odd one out and is **not** a contract: it takes a class that
**extends `MagicLinkNotification`**. Anything else is ignored — the package falls
back to the bundled notification without raising, so a wrong class-string looks
like it worked.

To name a tenant in the mail or greet the recipient by name, do not subclass the
notification: point `mail_identity` at a `MailIdentity`, which is asked with the account
for `applicationName()` and `greeting()` in the request that issues the credential. The mail
that goes out stays `MagicLinkNotification`, so assertions on that class keep passing. It runs
only for addresses that resolve, so keep it cheap; an exception from it is reported and the
mail goes out under the bundled name and greeting.

### Invitations — for somebody who has no account yet

A magic link signs in a user who exists. To onboard an address that has no account, use
the invitation channel, never the sign-in flow (which would sign a non-member in):

```php
// config/email-magic-link.php
'invitations' => [
    'enabled' => true,
    'handler' => App\Auth\AcceptInvitation::class,   // implements InvitationHandler
    'view' => 'auth.accept-invitation',               // your screen; the package ships none
],
```

```php
$invitation = app(\EmailMagicLink\Contracts\InvitationIssuer::class)
    ->invite('newcomer@example.com', context: ['roles' => ['editor']]);

Mail::to('newcomer@example.com')->send(new YouAreInvited($invitation->url));
```

A queued `YouAreInvited` needs `ShouldBeEncrypted` too: the invitation URL is a credential.

The handler's `accept()` runs inside the transaction that spends the token: create the
account, set the password, return the user to sign them in (or `null` to accept without a
session). Two routes register while it is on: `GET|POST /magic-link/invitation/{token}`.
`revoke($email)` withdraws every open invitation for an address on the default guard; pass the
guard to reach another one: `revoke($email, 'admin')`. Where several tenants invite on their own,
pass the tenant as `scope:` to `invite()` and `revoke()`: an invitation then supersedes and revokes
only within its scope, and the handler reads it back as `$invitation->scope`.

### Multi-tenancy

An application that swaps its cache per tenant discards Laravel's rate limiter and every
named limiter with it. Call `app(EmailMagicLink\Support\RateLimits::class)->define()` after the
swap, and put the tenancy middleware into `routes.middleware`; leave `prune.schedule` off
and run `email-magic-link:purge` through the tenancy runner instead.

Tenants that share one cache keep the cache and point `tenant_scope` at a class implementing
`EmailMagicLink\Contracts\TenantScope`, whose `current()` answers the tenant of the request,
read from the request itself, such as its host. The resend counts, the rate-limit buckets of
an address and the lock of a code then carry it, so requests for an address in one tenant no
longer use up its window in another. Bind it only where every account belongs to one tenant.

## Anti-Patterns

- Do not consume the token on `GET`, and do not remove the confirmation page.
  That page is the scanner- and prefetch-safety property, not a UX wart.
- Do not branch on whether an email address exists. Every response on the request
  path is deliberately identical so account existence never leaks; reintroducing a
  "no such user" message undoes it.
- Do not raise `link_ttl` to days to avoid expiry complaints. Lengthen the resend
  cooldown instead, or switch to bounded multi-use links.
- Do not assume `resend.enabled` turns off the resend guard everywhere. It governs
  this package's request endpoint only; keys your own application guards with the
  same contract stay guarded. (Before 0.19.0 it was global — if you pinned it to
  `true` as a workaround, you can stop.)
- Do not treat the passphrase gate as two-factor. It is a shared secret on the
  link; a passphrase-gated link for a 2FA user still goes through the Fortify
  challenge.
- Do not keep the issuance lock and the resend counters in a store that loses keys
  before their time: a Redis whose `maxmemory-policy` is anything but `noeviction` or
  that runs without `appendonly yes`, Memcached, or the default store, which
  `cache:clear` and `optimize:clear` flush. A lost counter forgets the cooldown, and a
  lost lock lets two credentials go out for one address.
- Do not guess at behavior this skill does not cover. The full reference is at
  <https://docs.pushery.com/email-magic-link-for-laravel/>.
