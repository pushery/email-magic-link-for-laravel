<p align="center">
  <a href="https://github.com/pushery/email-magic-link-for-laravel">
    <img src="https://raw.githubusercontent.com/pushery/email-magic-link-for-laravel/main/art/header.png" alt="Email Magic Link for Laravel" width="100%">
  </a>
</p>

# Email Magic Link for Laravel

[![Latest Version](https://img.shields.io/packagist/v/pushery/email-magic-link-for-laravel.svg)](https://packagist.org/packages/pushery/email-magic-link-for-laravel)
[![PHP Version](https://img.shields.io/packagist/dependency-v/pushery/email-magic-link-for-laravel/php.svg)](https://packagist.org/packages/pushery/email-magic-link-for-laravel)
[![Laravel Versions](https://badge.laravel.cloud/badge/pushery/email-magic-link-for-laravel?style=flat)](https://packagist.org/packages/pushery/email-magic-link-for-laravel)
[![License](https://img.shields.io/packagist/l/pushery/email-magic-link-for-laravel.svg)](LICENSE)

[![Tests: Pest 5](https://img.shields.io/badge/tests-Pest%205-8BC34A.svg)](https://pestphp.com)
![Coverage: 100%](https://img.shields.io/badge/coverage-100%25-brightgreen.svg)
![Type coverage: 100%](https://img.shields.io/badge/types-100%25-brightgreen.svg)
[![PHPStan: level 10](https://img.shields.io/badge/PHPStan-10-blue.svg)](https://phpstan.org)
[![Code style: Pint](https://img.shields.io/badge/code%20style-pint-orange.svg)](https://laravel.com/docs/pint)
![Tested on: PostgreSQL 18 + MySQL 8.4](https://img.shields.io/badge/tested%20on-PostgreSQL%2018%20%2B%20MySQL%208.4-336791.svg)
![Mutation: ≥93%](https://img.shields.io/badge/mutation-%E2%89%A593%25-blueviolet.svg)

Passwordless email authentication for Laravel — magic links and one-time codes — that works **standalone** or alongside **Laravel Fortify**.

Plenty of packages send a magic link. This one is built around two properties most of them get wrong:

- **A correct, no-bypass Fortify two-factor handoff.** A user with two-factor authentication enabled is handed to Fortify's own challenge in a not-yet-authenticated state; the login completes inside Fortify only after the code is verified. Unless you turn the handoff off yourself, no path signs a two-factor user in without the second factor.
- **Scanner-safe and prefetch-safe link consumption.** The emailed link is a signed, inert `GET` that only renders a confirmation page. The single-use token is spent solely by an explicit `POST`, so SafeLinks, Mimecast, Proofpoint and browser prefetch cannot burn the link before the human clicks "Sign in".

## Installation

```bash
composer require pushery/email-magic-link-for-laravel
```

Requires PHP 8.4+ (tested on 8.4.27, 8.5.x and 8.6.x) and Laravel 13+, and is tested on PostgreSQL 18.7 and MySQL 8.4.13. Laravel Fortify (`^1.39`) is optional and only needed for the two-factor handoff. Beyond the framework, the package requires only `nesbot/carbon`, `symfony/console`, `symfony/http-foundation` and `symfony/polyfill-intl-idn`, all of which every Laravel application already installs.

The sign-in looks up the address it was given in lowercase, and the database's collation decides what matches. A domain outside ASCII is looked up in both of its spellings, `bücher.example` and `xn--bcher-kva.example`, because the browser decides which of the two arrives. On PostgreSQL and SQLite an address stored with capitals is never found, and the request answers as it does for an unknown address. Store addresses lowercase, or bind a `UserLookup` of your own; [Contracts](https://docs.pushery.com/email-magic-link-for-laravel/reference/contracts) says why the package does not compare without regard to case itself.

## Documentation

**Full docs at [docs.pushery.com/email-magic-link-for-laravel](https://docs.pushery.com/email-magic-link-for-laravel/)**

- [Installation](https://docs.pushery.com/email-magic-link-for-laravel/installation) — the installer, the migration, the publish tags, and the queue worker the emails need
- [Quick start](https://docs.pushery.com/email-magic-link-for-laravel/quick-start) — the routes the package registers and the flow a user walks through
- [Configuration](https://docs.pushery.com/email-magic-link-for-laravel/configuration) — the three Fortify setups, token lifetimes, and the invalid-link response
- [Minting links and codes yourself](https://docs.pushery.com/email-magic-link-for-laravel/features/issuing-links-and-codes) — deliver a credential over SMS, chat, or your own transactional email
- [Security model](https://docs.pushery.com/email-magic-link-for-laravel/security-model) — every threat the package is designed against and the decision that addresses it

## What it does

- **Magic links and one-time codes** — pick either, or offer both.
- **A complete browser flow, registered by the package** — the routes, the screens, and the emails; point your "log in" link at one route name.
- **A Mint API** — issue a signed link or a code and get it back without sending anything, to deliver over any channel you like.
- **Bounded multi-use links** — hand out a link redeemable N times, with the counter decremented in the same conditional `UPDATE` that consumes it, so concurrent redemptions can never exceed the limit.
- **Passphrase-gated links** — require a shared secret, delivered out of band, before a high-value link is consumed.
- **A resend guard** — an escalating cooldown plus a rolling hourly cap, so a repeatedly clicked "send again" cannot flood an inbox. Reusable for your own endpoints.
- **Invitations** — the other half of the story. A magic link can only sign in somebody who already exists; an invitation puts an account *into service* for an address that has none yet. The package issues the token, supersedes the previous one when you re-invite, refuses every dead one identically, and spends it exactly once — your application decides what accepting one means.
- **A JSON contract** — stable statuses and error codes for first-party SPA and mobile clients.
- **Multiple guards** — sign in to an `admin` guard alongside `web`, on an allowlist that keeps guards un-enumerable, or let a resolver of your own choose the guard by host.
- **"Stay signed in", if you offer it** — one switch puts an unchecked box on the confirmation screen and the code form. A ticked box keeps the person signed in past the session lifetime, through the two-factor handoff too; an accepted invitation never does.
- **Bundled locales** — English, German, Spanish, French, Italian, Dutch and Portuguese, plus the `en-GB`, `en-US`, `pt-PT` and `pt-BR` regional variants under both spellings. Both spellings are shipped on purpose: Laravel's own documentation prescribes the underscore form (`pt_BR`), while the hyphenated language tag (`pt-BR`) is what a browser sends, and a file under only one of them is unreachable for a host that uses the other. A regional tag the package does not ship, such as `de-AT` or `fr-CA`, reads the bundle of its language.
- **Styled screens, or none of ours** — the sign-in views render with [WireKit](https://www.wirekit.app) when it is installed, fall back to dependency-free Blade when it is not, and can be published and rewritten either way. Browser support follows WireKit's floor on the styled path and the browser's own defaults on the plain one; see the [documentation](https://docs.pushery.com/email-magic-link-for-laravel/#browser-support).
- **A sign-in eligibility gate** — one contract decides whether a suspended, dormant or never-verified account may be handed a session. The request form asks it before it issues anything, and every redemption asks it again, so a credential that left the building before the suspension does not outlive it. A refused account is answered exactly like an address nobody registered.
- **Designed to fail closed** — tokens hashed at rest, nothing serialized into a token, a single race-free conditional claim, and responses that never reveal whether an account exists.

## Built by PUSHERY

This package is built and maintained by [PUSHERY](https://www.pushery.com) — a Berlin-based studio building Laravel applications, SaaS products, and open-source tools.

The sign-in screens render with [WireKit](https://www.wirekit.app), PUSHERY's open-source Livewire UI kit, when the application installs it. Browse the rest of our work at [pushery.com](https://www.pushery.com).

## Security

Found a vulnerability? See [SECURITY.md](SECURITY.md) for the supported versions and how to report it.

## Versioning

This package follows [Semantic Versioning](https://semver.org). It is in its `0.x` line while the public API settles; the backward-compatibility promise begins at `1.0.0`.

## License

The MIT License. See [LICENSE](LICENSE).
