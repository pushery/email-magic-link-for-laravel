# Changelog

All notable changes to this package are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres
to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.48.4] - 2027-01-01

### 🐛 Fixed

- **An application on a WireKit older than 2.76.0 can keep the designed sign-in screens.** Since 0.48.3 the WireKit screens render only from WireKit 2.76.0 upwards, and beside an older release the plain screens render, although the WireKit screens are the same as in 0.48.2. `ui.mode` (`EMAIL_MAGIC_LINK_UI`) now also takes `wirekit`, which renders them beside any installed release. `auto` stays the default and behaves as before, and without WireKit the plain screens render in every mode. An older release may lack something the screens pass to its components, so each screen is worth a look. `email-magic-link:doctor` says when `auto` shows the plain screens because WireKit is too old, when `wirekit` is set without WireKit installed, and when `ui.mode` holds a value that counts as `auto`.

### 🔒 Security

- **A form sent twice no longer signs in after a new password, a new remember token or `revokeFor()`.** A second request within a minute of a sign-in is answered as that sign-in only while the account also has the password and the remember token it had then, and `revokeFor()` was not called for that account and guard since. Otherwise it gets the answer to a spent link, code or invitation. A remember token is compared only where the account had one or got one by signing in, so a double click on a first sign-in that remembers the person is answered as before. The note in the cache holds the password hash and the token as keyed hashes. `revokeFor()` keeps its mark for two minutes in the store `state_store` names, or in the default store, and where writing it throws, the exception reaches the caller after the open links and codes are spent. A sign-in noted before the update is not repeated.

## [0.48.3] - 2027-01-01

### 🐛 Fixed

- **On MySQL, the `InvitationRejected` event names the right reason for the click that lost a race.** Where another request accepted the invitation in the meantime, the event and the result of `claim()` could say that the token is unknown instead of already used, and unknown instead of revoked where the invitation was withdrawn. It happened only with `APP_PREVIOUS_KEYS` set, or inside a transaction of the caller that had read from the database before. The invitation was accepted only once either way, and the page a visitor sees is the same for every reason, as before.
- **An invitation the application's own model hides is no longer marked as accepted.** The claim writes `accepted_at` with a statement no global scope reaches, and only then reads the row through the model mapped in `email-magic-link.models`. Where that model hides it, by a soft delete or a tenant's scope, the acceptance was refused but the row stayed spent: it counted as accepted and could not be accepted once shown again. The write is now rolled back, and the refusal is the same as before. A transaction the caller holds around the claim stays open with what it wrote. Rows marked this way earlier are left as they are.
- **`email-magic-link:install` keeps an existing file when code calls it with `--force` switched off.** A switch handed over from code can arrive as text, as in `Artisan::call('email-magic-link:install', ['--force' => 'false'])`. The command took every text but the empty one and `0` for on, so `false`, `no` and `off` overwrote the published config, and `--views` published the views the same way. It now reads `1`, `true`, `yes` and `on` as on, `0`, `false`, `no` and `off` as off, and refuses any other value before it changes anything. Nothing changes on the command line.

### 🔒 Security

- **A form sent twice no longer signs in an account that has another address by then.** A second request within a minute of a sign-in is answered as that sign-in only while the account carries the address it carried then. Otherwise it gets the answer to a spent link, code or invitation. Another case of the address, or another spelling of its domain, is the same address. The note in the cache holds the address as a keyed hash, and a sign-in noted before the update is not repeated.

## [0.48.2] - 2026-12-29

### 🔒 Security

- **An address over its length is refused before its format is read.** On Laravel before 13.43 the `email` rule read an address of any length in full, in a time that grows with the square of its length, because it ran in front of the rule for the length. The form that asks for a link and the one that takes a code need no sign-in, so anyone could send such a request. The check of the address now stops at its length, and an address over 255 characters gets that one message where it could get two before.

## [0.48.1] - 2026-12-27

### 🔒 Security

- **The session keeps no link that is still good.** The URL of a confirmation or invitation page is in the session while its request runs and no longer, and the session then has the previous page it had before. A `redirect()->back()` in an own `InvalidLinkResponder` and a failed validation in an invitation handler return to the page of the link, as before. A `redirect()->back()` from a later page does not lead to the link. Neither does a `redirect()->intended()` after a middleware such as `auth.session` has sent the visitor to the sign-in. After a failed validation, `old()` has every field except `expires`, `signature` and those that hold the token or the signature.

  **Upgrade:** an application that caches its routes builds the cache again when it takes this version, with `php artisan route:cache` or `php artisan optimize`. Routes cached before the update run without the change.

## [0.48.0] - 2026-12-24

### 🔧 Changed

- **`symfony/polyfill-intl-idn` is required by name.** The package writes a domain outside ASCII in both of its spellings with `idn_to_ascii()` and `idn_to_utf8()`, which the polyfill provides where the `intl` extension is missing. Every application has it already, because `laravel/framework` requires `egulias/email-validator`, which requires it.

### 🐛 Fixed

- **A sign-in mail keeps a mail address in the letters of any script as it was typed.** Where the greeting a `MailIdentity` gives, or the name of the application, held an address such as `ada@exámple.com`, its dot became a look-alike character. The package breaks a web address in these two so that no mail program links it, and it took only an address in ASCII for a mail address.
- **An account whose address has a domain outside ASCII signs in from every browser.** Such a domain has two spellings, `bücher.de` and `xn--bcher-kva.de`, and both name one inbox. Chrome and Edge send the second from a field of the type `email`, Firefox sends what was typed, and Safari sends nothing. An account that held the other spelling got the answer of an unknown address and no mail. The shipped lookup asks for both spellings now, and the request limits, the wait between two sends and the invitations take both for one address. The bundled screens ask for the address in a field of the type `text` with an email keyboard, so Safari sends the form as well.

  **Upgrade:** an application that published the views has its own `request.blade.php` and `code.blade.php`, plain or under `wirekit/`. With `type="text" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false"` in place of `type="email"` there, Safari sends an address with such a domain, and no phone corrects what somebody types. A `UserLookup` of the application's own is asked once, for the address as it was submitted, so it looks for the other spelling itself where its accounts can have one.
- **An invitation leaves the open invitation of a look-alike address alone.** MySQL's default collation leaves accents out, so it takes `anna@bücher.de` for `anna@bucher.de`. An invitation to the one withdrew the open invitation of the other, and so did `revoke()`. Both go by the inbox an invitation was issued to now.

### 🔒 Security

- **A greeting and the name of an application open no web page from a sign-in mail, also where they hold an `@`.** The mails set both as text and break a web address in them, so that no mail program links it. That holds now for an address with an `@` behind `www.`, `http:`, `https:` or `ftp:` as well, and for one with characters in it that a browser or a mail program leaves out, such as a soft hyphen or a blank.
- **The address of a confirmation or invitation page stays on that page.** Its path is the credential, and a link that was opened and not used is still good. Other sites did not receive the address, but the next page of the application did, where a third-party script could read it in `document.referrer`. Every response at such an address sets `Referrer-Policy: no-referrer` now, and both bundled layouts repeat it in a meta tag. The pages without a token in their address keep `same-origin`, and a response that already carries `no-referrer` keeps it. A failed validation in an invitation handler and a `redirect()->back()` in an own `InvalidLinkResponder` return to the page the form was sent from, as before.

  **Upgrade:** an application that published the views has its own `layout.blade.php` and `wirekit/layout.blade.php`, and the meta tag in them wins over the header. Replace `<meta name="referrer" content="same-origin">` there with the condition the bundled layout has in that place, or remove the tag.

## [0.47.0] - 2026-12-21

### ⚠️ Breaking

- **The migrations run from the package, and no tag publishes them.** The tag `email-magic-link-migrations` is gone, and the umbrella tag `email-magic-link` publishes the configuration, the views and the translations. `php artisan vendor:publish --tag=email-magic-link-migrations` reports that there is nothing to publish and writes no file, and `email-magic-link:install` names the directory to copy the migrations from. An application that runs the migrations from the package notices nothing. One that keeps the tables in migrations of its own copies the files from `vendor/pushery/email-magic-link-for-laravel/database/migrations` under their own names, as the installation page describes, and the package stops loading its own once a copy of `*_create_magic_link_tokens_table.php` is there.

  **Upgrade:** an application that published the migrations with the tag keeps its copies. It copies each migration a later release adds from `vendor/pushery/email-magic-link-for-laravel/database/migrations` into `database/migrations`, renamed to start with the current date so that it runs after the copies it has, and runs `php artisan migrate`. A deploy script that publishes the tag can drop the call.

### 📚 Documentation

- **The invitations walkthrough configures its handler under the namespace the page defines it in.** The configuration named `App\Auth\AcceptInvitation` while the class below it is declared in `App\Invitations`, so a host that copied both with invitations switched on had its boot stopped by `InvitationsMisconfiguredException`. The Boost skill names the handler the same way, and calls `RateLimits` by its full name, which a namespaced file resolves as written.
- **The guide to a gated resource serves the download through a model of the application** instead of a helper the page never defined.
- **The command reference says what the purge does with invitations and what the doctor reports about it.** The purge clears the settled invitations whenever their table exists, also after invitations were switched off; the scheduled entry runs with `onOneServer()` and an overlap lock that lapses within one interval; and the doctor names tokens that expired or were used more than a day ago and are still stored.
- **The contracts page marks every secret parameter with `#[\SensitiveParameter]`, as the interfaces do**, on `MagicLinkIssuer`, `TokenStore` and `InvitationStore`, and its section on `ScriptNonce` links the configuration of the nonce. The events page shows the constructors of the two invitation events and that every event carries the request as `?Request`.
- **The configuration page shows `guard_resolver`, `eligibility`, `ui.layout`, `ui.sign_in_url` and `prune.chunk` in its blocks**, and the README and the installation page name `symfony/console` among the packages it requires.
- **The multi-tenancy guide says what the lock of an invitation couples where each tenant keeps its invitations in a database of its own.** The lock stays on the address and the guard there as well, so two tenants inviting one address take turns, and after a process died holding the lock, an invitation for that address in another tenant throws `LockTimeoutException` until `lock_hold_seconds` have passed. The contracts page names it under `TenantScope`.

## [0.46.0] - 2026-12-14

### ✨ Added

- **The person an accepted invitation invited, opening its link again signed in, is sent on as after the acceptance.** The link stays in the mail, and opening it again showed the refusal of a spent invitation to the very person it made a member. Signed in under the guard of the invitation and with its address, that person now goes to `invitations.redirect_to`. Everyone else still gets the refusal, which tells nobody whether a link was ever real. The default store answers this through the new `EmailMagicLink\Stores\FindsAcceptedInvitations`. A store of an application's own keeps the refusal until it implements that interface beside `InvitationStore`.
- **A sign-in form sent twice is answered as the sign-in it repeats across a `cache:clear`, once `state_store` names a store of its own.** The note of a sign-in made a moment ago stood in the default cache store, so a `cache:clear` or `optimize:clear` during a deploy removed it, and the second click of a double click within that minute was refused as a spent credential. `state_store` (`EMAIL_MAGIC_LINK_STATE_STORE`) names the store the note stands in. The note takes no lock, so the store needs none, and it can be the one `lock_store` names. `email-magic-link:purge` deletes the expired notes from that store as well. Unset, the note stays in the default store, as before.

### ⚡ Performance

- **On PostgreSQL the first page of the open invitations of a scope is read in index order.** The index of 0.44.0 found the open invitations of a scope, but the planner of PostgreSQL does not take `accepted_at IS NULL` as a fixed value of the column, so it sorted every open invitation of the scope before it returned the first page of `Invitation::openIn()`. Migration `0001_01_01_000008_index_the_open_invitations_of_a_scope_in_order_on_postgresql` puts a partial index over the scope and the order in its place on PostgreSQL, which holds the open invitations alone. MySQL and SQLite keep the index of 0.44.0.

  **Upgrade:** the migration runs with the next `php artisan migrate`. An application that publishes the package's migrations copies `0001_01_01_000008_index_the_open_invitations_of_a_scope_in_order_on_postgresql.php` from `vendor/pushery/email-magic-link-for-laravel/database/migrations`. A partial index an application added for the same list can go once it has run.

### 🐛 Fixed

- **After a migration of the package fails on MySQL or MariaDB, the session gets its own lock wait back.** The three seconds a migration bounds it to went back only when a migration ended, and now they go back as well when the next migration starts or the command ends.
- **The pruner of expired keys deletes only the files a file cache store wrote, finds them under a path that holds `[`, `*` or `?`, and no longer stops when another process deleted a file at the same moment.** A file that stays and cannot be read or deleted stops the prune with an error that names the file.
- **`TableLookup::qualified()` counts a table as `exists()` does.** A view, a sequence or an index under the name of a table no longer gets that table's schema in front: its name comes back unchanged, as for a table no query finds, so a schema lookup or an `ALTER` meant for the table never reaches another relation.
- **A double click sends a form of the WireKit screens once.** The confirm and the code form spend what they send, so the second request of a double click answered with the refusal of a spent link or code although the first one signed the person in, and a request form sent a second mail. Each form sets WireKit's `submit-once` now: the first submission goes, and every further one waits until the next page shows, or ten seconds where the answer leaves the page as it is. The plain screens load no script and stay as they were, with the `data-email-magic-link-form` marker for a script of the host.
- **A second click on a link, a code or an invitation after the answer to the first arrived is answered as the first one.** A form sent again within a minute of the sign-in it repeats is answered as that sign-in, and the note that answers it stood only under the session the first request came with. Signing in replaces that session, so a click after the first answer arrived, as on a page that takes seconds to leave, carried the new one and got the refusal of a spent credential while the person was already signed in. The note now goes under the session signing in leaves as well, and so does each repeat it answers. All of them end with the minute of the first sign-in, and another browser still gets the refusal.

### 🔒 Security

- **Requests for an address in one tenant no longer lock it out of another, once the application names the scope of a request.** The resend counts, the rate-limit buckets of an address and the lock taken while a code is issued were keyed by the address or the account alone. Under one cache, five requests for an address in any tenant used up its resend window in every other, and the requests needed no account. Two accounts with the same id in two tenants took the same lock, so a code requested for the second in the same moment was not sent. A class implementing the new `TenantScope` contract, named in `tenant_scope`, answers the scope of the current request, and each of those keys carries it. Without one, every key stays as it was. The lock of an invitation stays on the address alone, so two tenants inviting one address still take turns.

### 📚 Documentation

- **The cleanup guide names the counts the purge leaves behind.** The throttle middleware keeps the counts of the three limiters in `limiters` under an MD5 of the limiter's name and its key, outside the `email-magic-link:` prefix, so a database store keeps them after they expire. The guide says so and shows a scheduled query that deletes the expired rows of the cache table, or the store the limiter can move to instead.
- **The comment on `enabled` names every spelling that keeps the channel on or switches it off.** `true`, `(true)`, `on`, `yes` and `1` keep it on, and `(false)` switches it off like `false`, because Laravel's `env()` reads both bracketed forms before the package sees the value.
- **The configuration pages say what a switch does with a spelling that names neither on nor off.** The four switches read through `EnvSwitch::read()`, so such a spelling stops the boot with an error that names the variable, and the pages did not say so. The walkthrough says it for `EMAIL_MAGIC_LINK_ENABLED` and the reference for all four, with `(true)` and `(false)`, which switch, and `empty`, `(empty)`, `null` and `(null)`, which keep the default like an empty line.
- **The configuration page and the Boost skill say that the purge reaches the stores behind a failover store.** `email-magic-link:purge` prunes the package's expired cache keys in the stores a failover store writes to, as the guide on keeping the token table small already said. The configuration page and the skill named only the stores themselves.

## [0.45.0] - 2026-12-06

### ✨ Added

- **`fortify.guards_without_two_factor` names the guards whose users never sign in with a second factor.** The bridge warns at every boot about an allowed guard whose user provider differs from `fortify.guard`, and a guard for readers next to the one for staff gave that warning on every request and every scheduled task, with nothing to warn about. A guard named in the new key is left out of the warning. A user on it who does have two factors is still refused, as on any guard whose provider differs from Fortify's. The key defaults to an empty list, so nothing changes until a host names a guard.

### 🔧 Changed

- **The WireKit screens take WireKit from 2.75.0 on.** The development constraint on `pushery/wirekit` moved to `^2.75.0`, so a resolution with `--prefer-lowest` installs 2.75.0 and proves the screens against it, no longer against 2.74.1. A host on a WireKit older than 2.75.0 gets the plain views until it updates WireKit.

## [0.44.0] - 2026-12-01

### ✨ Added

- **The open invitations of a scope have a query of their own, and an index.** `Invitation::model()::query()->openIn($scope)` lists the invitations of one scope that are neither accepted nor revoked and not yet expired, oldest first, for an application that shows the invitations a tenant still has out. A new migration indexes that list by the scope, the two moments that close an invitation and the order, so it stays cheap in a scope with thousands of accepted invitations. Run `php artisan migrate` after the update. An application that publishes the package's migrations copies `0001_01_01_000007_index_the_open_invitations_of_a_scope.php` from `vendor/pushery/email-magic-link-for-laravel/database/migrations`.

### 🔧 Changed

- **`symfony/console` is a declared dependency.** Each command carries `#[AsCommand]`, which comes from the component. Every Laravel version the package supports installs it already, so no installation resolves differently.
- **A switch set to a spelling that says neither on nor off stops the boot.** This holds for `EMAIL_MAGIC_LINK_ENABLED`, `EMAIL_MAGIC_LINK_REMEMBER`, `EMAIL_MAGIC_LINK_RESEND` and `EMAIL_MAGIC_LINK_INVITATIONS_ENABLED`. A value such as `ture` kept the value the package ships. The boot and `config:cache` now stop with an `InvalidArgumentException` that names the variable, the value as written and every spelling for on and off. A missing or empty line and `empty`, `(empty)`, `null` and `(null)` keep the shipped value, as before.

  **Upgrade:** a host whose `.env` gives one of these variables another spelling corrects it, or deletes the line to keep the default.
- **The WireKit screens take WireKit from 2.74.1 on.** The development constraint on `pushery/wirekit` moved to `^2.74.1`, so a resolution with `--prefer-lowest` installs 2.74.1 and proves the screens against it, no longer against 2.73.0. A host on WireKit 2.74.0 or older gets the plain views until it updates WireKit.

### ⚡ Performance

- **A start of the console builds none of the package's commands.** `email-magic-link:doctor`, `email-magic-link:install` and `email-magic-link:purge` carry `#[AsCommand]` with the name of their signature, so Laravel keeps each in the map of its loader and builds it only when it runs. Before, every start of a host's console built all of them through the container, for each run of the schedule, each queue worker and each `artisan` call, whatever ran.

### 🐛 Fixed

- **`email-magic-link:purge` deletes the package's expired cache keys from a file, a storage and a failover store as well, and from the store of the rate limiter.** It deleted them from a database store alone, so an application on a file store kept the note of every past sign-in and the resend record of every address that never signed in for good. It now reads the default store, `cache.limiter` and the store in `resend.store`, and in place of a failover store the stores it writes to. A file or a storage store names each file by the hash of its key, so there every expired file goes, the counts of the rate limiters among them, which the store already treats as missing. In a database store the resend records go wherever the purge finds them, so a record left in the default store from before `resend.store` named a store of its own goes too. On a file or a storage store the purge now prints the line `Purged N expired cache key(s).` when one went.

### 📚 Documentation

- **The requirements name the versions the package is tested on.** PHP 8.4.27, 8.5.x and 8.6.x, PostgreSQL 18.7 and MySQL 8.4.13, in the README and on the start page of the documentation.

## [0.43.0] - 2026-11-23

### 🔧 Changed

- **`email-magic-link:doctor` names tokens a purge should have deleted a day ago.** It reported a purge that nothing schedules, and a purge that is scheduled and fails every night passed that check. Tokens that expired or were used more than a day ago now show that no purge has run in that day.

### 🐛 Fixed

- **Livewire's style block on the WireKit screens carries the nonce of `ui.script_nonce`.** `@wirekitScripts` makes Livewire inject its assets, and Livewire took the nonce of the injected style block from Vite alone, so a host that resolves its nonce through `ui.script_nonce` and not through Vite got a style block without one, which a strict `style-src` refuses and the browser console reports. The WireKit layout now writes the block itself, with the page's nonce, where Livewire would inject it, and Livewire injects no second one.

### 📚 Documentation

- **The package description fits a search result.** The description in `composer.json`, which Packagist shows as the description of the package page, ran past the roughly 160 characters a search result shows, so the result cut it off mid-sentence. It now says what the package does within that length.
- **The examples of the Boost skill set every variable they read.** The examples for issuing a link or a code read `$user`, and the one for a channel of the application's own `$sharedSecret`, without setting it, so code copied from them stopped at its first call. Each now sets what it reads.
- **The documentation says that the `octane` store of Laravel Octane is out of the pruner's reach.** The store keeps an expired entry in a table of a fixed number of rows, `octane.cache.rows`, until its key is written again or the server restarts, and the scheduler, where the pruner runs, sees an empty store. Once the table is full, writing a new key fails, so the documentation advises against making `octane` the default cache store of an application that runs this package.
- **The documentation of the limiters says where a visitor can claim another source.** Below `laravel/framework` 13.43.0, an application that configures no trusted proxy and whose web server answers any host name takes a header the visitor sends as the mark of a Forge or Vapor proxy (GHSA-559m-v249-7qw2), so each request can come from another source and only the axis per email or per token still counts. The configuration page names the framework update, trusted proxies and a web server that answers only the application's host names as the ways to close it.

## [0.42.0] - 2026-11-20

### 🔧 Changed

- **`Support\MigrationLocks` is internal.** 0.38.0 added it as public API, for a migration of this package that alters a table and is published into an application. No migration of this package calls it, so the class leaves the public API: an application that calls it from a migration of its own keeps working until a later release changes or removes it.

### 🐛 Fixed

- **The sign-in code in its mail is large, dark and spaced.** In its panel it stood at the size and in the gray of the theme's body text, where it is the one thing the mail is for. The mail renders with the package's own theme now, which starts from the application's theme and adds that one rule; the text part still prints the code alone.
- **A short application name stays on one line in the first sentence of a mail.** "Use the button below to sign in to Linen & Co." broke after "Linen &" at the width of a phone. A name of up to 24 characters keeps its words together now, and a longer one may still break where it has to.
- **The sign-in code stands apart in its mail.** It stood as one more paragraph between the sentence that announces it and the one that says when it expires. The mail with a code renders through `email-magic-link::mail.code` now, Laravel's notification template with the code in a panel, and the text part carries the code alone, without a mark a reader could copy along. A host that published Laravel's notification template to restyle every mail publishes the package's views to restyle this one.
- **The WireKit request and code screens draw no asterisk.** Every field on them is required, and an asterisk beside the email address explained nothing while the code field carried none. The email fields say they are required with `aria-required` now, as the plain screens draw no mark either, and an empty address is refused as before.
- **A field's error on the plain request and code screens is a polite live region, as on the WireKit screens.** WireKit makes the error line of each field a polite live region, so a screen reader reads a message that appears or changes there, and the plain screens wrote the same line without one. The line on the request screen stays out of it while it counts down a held-back resend, where it changes every second, as it does on the WireKit screen. A host that published the views publishes `request.blade.php` and `code.blade.php` again.
- **The code screen no longer says a code was sent.** Its introduction read "We emailed you a one-time code" while the box below it said a code goes out only if an account matches the address, which is the answer the package gives on purpose, so that the screen does not tell who has an account. The introduction asks for the code from the email now, in every language of the package.
- **The code boxes of the WireKit code screen start where their label starts.** The row was centered in its field, so on a phone, where an eight-character code splits into two rows of four, both rows stood away from the label above them and the button below them. The boxes now start at the same edge.
- **`email-magic-link:purge` runs once at a time also where nobody passed `--isolated`.** Laravel takes a command's isolation lock only where the option is set, so a schedule line without it, such as the one the command's own docblock shows, or a run started by hand, could start beside a run under way. The command sets the option itself now, and a second run ends at once with the line Laravel prints for it.
- **The sign-in screens take WireKit only from 2.73.0 on.** The choice asked only whether WireKit was installed, while the WireKit screens pass props an older release does not have, so a host on such a release got a screen that failed to render. Below 2.73.0, the first release with every prop they pass, the plain screens render, and the `suggest` entry names that release.
- **`email-magic-link:purge` also deletes the package's expired keys from a database cache store.** A database store deletes the row of an expired key only when that key is read again, and nothing in Laravel prunes its table, so the note of every sign-in made from a session and the resend counters of every address that asked for a link and never signed in stayed in the table for good. The purge now deletes the expired rows of those keys from the default store and from the store in `resend.store`, a thousand to a statement, and reports them on a line of their own that appears only when one went. On any other store nothing changes.

### 📚 Documentation

- **A call the pages write with arguments runs as written.** A few pages named an instance method in the form `Class::method($argument)`, which PHP refuses as a static call. They write it through the container now: `app(Class::class)->method($argument)`.
- **The descriptions of the documentation pages fit a search result.** Each page that described itself in more than about 160 characters says first what it answers, within that length, so a search result shows the description whole.
- **The configuration page names every way a store loses the package's state, and the stores that keep it.** Its section on what the cache instance has to survive named eviction and a restart without AOF, and recommended a connection of their own for `lock_store` and `resend.store` only on an instance that evicts. It now names the note of a sign-in made a moment ago beside the lock, the counters and the rate-limiter buckets, Memcached's LRU without `-M`, a flush by `cache:clear` or `optimize:clear` that empties the whole Redis database of the store or every row of a database store, and `appendonly yes`. It recommends a store of their own for `lock_store` and `resend.store`, a Redis with `noeviction` and persistence or a database store with a table of its own, leaves Memcached out, and says that a Redis under `noeviction` that has filled up refuses every write. The resend guard page, the token cleanup guide, the command reference and the Boost skill say the same.
- **The README and the documentation pages say what the package does by default.** The features list, the quick start, the start page and the page on the two-factor handoff promised a result without setup and named nothing a reader could check. They now name the routes, the screens and the mails the package registers, and the guard the package and Fortify both sign in on unless the application configures another. The footer of the README says when the sign-in screens render with WireKit.
- **The examples that open with `use` lines import every class they name.** The resend guard page typed its endpoint with `Request` and `Response`, and the extension points page bound `MyAuthenticator`, without importing either, so the example copied into a controller or a service provider resolved those names in the namespace of that file. Both now import them.
- **The Boost skill publishes the migrations once, and only after it asks for `ignoreMigrations()`.** Its configure step was a single block that ran the umbrella tag `email-magic-link` and then `email-magic-link-migrations`, and Boost hands the skill over as a workflow whose blocks run in order, so following it published every migration twice under two dates, and nothing in the skill named `ignoreMigrations()`. The step now publishes the configuration alone, names the other tags in a table, and publishes the migrations in a block below the paragraph that asks for `EmailMagicLinkServiceProvider::ignoreMigrations(tablesExist: true)`. It names `magic_link_tokens` and `email_magic_link_invitations`, the two tables a copy under another name would create a second time, and how to take over a migration a later release adds.

## [0.41.1] - 2026-11-11

### 🐛 Fixed

- **An application name that ends on a period no longer doubles the period in the link mail.** The line above the button ends on the application's name in English, Spanish, French, Italian, Dutch and Portuguese and sets its own period after it, so a name such as `Acme Inc.` came out as `Acme Inc..`. The line now ends on the name's own period. The German line, the code mail and the salutation set no period right after the name and read as before.

## [0.41.0] - 2026-11-09

### ✨ Added

- **`ui.heading_level` sets the level of the card's heading inside a host's layout.** A host layout that already carries a level-one heading, such as its logo, sets `2`, and the main heading of each WireKit screen sits below it. It applies only while `ui.layout` frames the screens: in the package's own layout the card is the page's only heading and stays at level 1. A level outside 1 to 6 is logged at `warning`, and the heading stays at 1.

### 🐛 Fixed

- **An e-mail address in a typed greeting keeps its characters in the sign-in mail.** The mail sets a typed greeting and the name of the application as text, and it wrote the dot of a domain with a look-alike character so that no mail program would link it. An e-mail address came out with that look-alike too, such as one a greeting names the user by, so a mail program did not offer it as an address and a copy of it was not the address that was typed. An address now stays as typed; a web address is still broken as before.

### 🔒 Security

- **The credential of a sign-in stays out of the trace of a failure.** The stores marked the plain token of a link, the address and code of a sign-in by code and the token of an invitation, and the sign-in handed the same values on unmarked, joined into one credential. A failure while signing a person in, such as a lost session store, put that credential into the trace where `zend.exception_ignore_args` is off, as `php.ini-development` sets it, and an error tracker reads the arguments of every frame. Every parameter that takes a token, a code, a passphrase or such a credential is marked with `#[\SensitiveParameter]` now, the contracts included.

### 📚 Documentation

- **The documentation shows the screens and mails it describes.** The quick start shows the flow from the address to the page a link opens, the overview shows that page with its signed address, the page on one-time codes shows the mail and the screen a code is typed into, and the page on the WireKit screens shows one screen with WireKit and with the plain views. Each image is rendered from the package itself, nothing in it drawn by hand.

- **The README names the spelling a stored address needs.** The sign-in looks up the lowercased address exactly, so on PostgreSQL and SQLite an address stored with capitals is never found, and the request answers as it does for an unknown address. Only the contract reference said so. The installation section says it now and links the reasons.

## [0.40.0] - 2026-11-08

### ✨ Added

- **The application can choose the guard of a request, by host or by anything else the request cannot pick.** A request named its guard in a `guard` field, and listing a guard in `guards` let every request pick it on every host. A class implementing `GuardResolver`, named in `guard_resolver`, now decides the guard when a link or a code is issued and again when one is redeemed, so the readers of a site sign in on the site's host and the team on the application's host, and a link issued on one host opens no session on another. Its answer has to be `guard` or one listed in `guards`. Without it the `guard` field chooses from `guards` as before.

### 🔒 Security

- **A greeting and an application name somebody typed reach the sign-in mail as text.** The mail is Markdown, and a name typed as `[Sign in](https://…)` arrived in it as a real link. The greeting a `MailIdentity` returns as a string and the application's name in every line of the mail are now set as text: their Markdown stays characters, and a web address in them is written so that a mail program does not link it. `MailIdentity::greeting()` may also return an `Htmlable`, which is set as it is.

  **Upgrade:** a greeting that used Markdown on purpose now shows its characters. A greeting returned as an `Htmlable` is set as it is, so one built as Markdown keeps its formatting, and what it takes from the user is then the application's to escape.

## [0.39.1] - 2026-11-07

### 🐛 Fixed

- **The scheduled purge starts on one server where several run the scheduler.** The entry `prune.schedule` registers carried `withoutOverlapping()` only, which keeps a run from starting while another is still going, so two servers could each start a purge in the same minute once the first had finished. It now adds `onOneServer()`, which takes its lock from the same cache store and holds across servers that share it.

  **Upgrade:** an application that added `onOneServer()` to the package's entry itself can drop that line.

## [0.39.0] - 2026-11-03

### ✨ Added

- **`ui.errors_view` renders an error summary of the application at the top of the WireKit screens.** It names a view that the sign-in, code and confirmation screens render at the top of the card with `$errors`, for an application whose forms show their errors in one `role="alert"` list. While it is set, the form tells WireKit's fields not to announce their errors as well, and the confirmation screen leaves its error alert to the summary. Without it nothing changes. The plain Blade screens do not read the key.

- **A host frame decides the card's width and spacing.** The shell around the card takes its width and padding from `--eml-card-max-width`, `--eml-card-padding` and, on the code screen, `--eml-code-card-max-width`, each with the earlier value as its fallback, so a frame named by `ui.layout` that decides width and spacing itself sets them and the card follows.

- **`captcha_view` renders a captcha widget inside the bundled request forms.** The `captcha` guard verifies a token the browser posts, and the widget that writes the token had no place in the bundled forms, so an application that used the guard copied the request template and left the update path. Both bundled forms, the WireKit one and the plain one, now include the view `captcha_view` names inside the `<form>`, before the submit button. A name that resolves to no view fails with a `CaptchaMisconfiguredException` that names the key.

- **The bundled forms carry `data-email-magic-link-form`, so a host script can hold a second click back.** A double click sent a form twice, and the second request found the link, the code or the invitation the first one had spent, so the browser showed the refusal although the person was signed in. Every form of both bundled screen sets carries the attribute, set to `request`, `code` or `confirm`, and the screens guide shows a script that holds the second submission back.

### 🔧 Changed

- **The bundled screens link the application's sign-in page in every state, call a second send a resend, and title the sent state.** Where `ui.sign_in_url` names a page, the sign-in, code and confirmation screens of both view trees link to it below their button, not only after a refusal. After a send, and while a resend is held back, the send button reads `request_resend_link` or `request_resend_code`, because pressing it sends another mail. The sent state carries the title `status_sent_title` and, below the status, the optional hint `status_sent_hint` about the spam folder, which an empty translation switches off. All four strings ship in every bundled language.

  **Upgrade:** a copy of the views published before keeps the earlier screens. `php artisan vendor:publish --tag=email-magic-link-views --force` brings the change, and a browser test of the application that presses "Send sign-in link" a second time on the same page now presses "Resend sign-in link".

### 🐛 Fixed

- **An address or a guard sent as a list is refused at its field.** Laravel flashes the whole input back when validation refuses it, and the sign-in forms wrote `old()` into their fields as it came: a list reached `htmlspecialchars()` in the plain views and a string cast in the WireKit views, and the refusal ended on an error page. The forms read the refused input as text now, a list as an empty field.

  **Upgrade:** an application that published the views republishes them with `php artisan vendor:publish --tag=email-magic-link-views --force`.

- **The resend countdown holds back the form it stands in.** It took the first form of the `<main>` around it, so a form that a host layout, a header view or a language switcher put above the card was held back, while the request form stayed free. It now takes the form it stands in, and failing that the request form by its `data-email-magic-link-form` attribute.

- **The second request of a double click is answered as the sign-in it repeats.** It carried the session the first request had replaced and the link, the code or the invitation that request had spent, and got the refusal of a spent credential although the person was signed in. Where both match a sign-in made within the last minute, the second request now signs the person in again through the same authenticator, so a second factor is still asked for, and an invitation that signed nobody in gets the same redirect. The invitation handler is not asked twice, and `MagicLinkVerified` and `InvitationAccepted` are announced once.

- **`email-magic-link:doctor` warns about a shared PostgreSQL lock connection only where the framework's lock still ends the transaction.** From laravel/framework 13.39.0 the database cache store takes its lock with `insertOrIgnore()`, so a key another issue holds no longer aborts the transaction an `invite()` or `issueLink()` runs in: the lock waits and times out as it does on a connection of its own, and the issue-lock line stays quiet. Before 13.39.0 the line reports as before and names the update as a third way out.

- **A set but empty `EMAIL_MAGIC_LINK_ENABLED` keeps the channel on.** `env()` hands an empty variable back as `""`, which the master switch read as off, so a line copied empty from an `.env` template made the package inert without a message. An application that reads the same variable with an empty value as not set, to list its ways to sign in, then counted a channel that was off, and its check for at least one way passed while nobody could sign in. The shipped config and `MagicLinkConfig::enabled()` now read an empty or blank value as not set, the way `EMAIL_MAGIC_LINK_RESEND` already reads. `false`, `off`, `no` and `0` still switch the channel off.

  **Upgrade:** a config published before keeps the earlier line. Replace it with `'enabled' => EnvFlag::protection(env('EMAIL_MAGIC_LINK_ENABLED', true), true),` and import `EmailMagicLink\Support\EnvFlag`, or leave the variable unset rather than empty.

### 🔒 Security

- **No cache key names a client's address, a mail address or a token any more.** The rate limiters keyed the address raw and the mail address and the token as a plain SHA-256, the framework turned a named limiter's key into `md5()` of its name and that key, and the issuance lock and the resend record took a plain SHA-256 of the address. Sentry and Flare record every cache key they see, and each of those hashes can be tried back. Every subject is now hashed with the application key, and the same subject still counts against the same bucket.

  **Upgrade:** the counts, the resend records and the lock names start afresh once with this version. While two releases run side by side during a deploy, they do not share the issuance lock for one address, so deploy in one step where you can.

## [0.38.0] - 2026-10-21

### ✨ Added

- **`Support\MigrationLocks::bound()` bounds how long a migration waits for a lock.** A migration of this package that alters a table calls it first in `up()` and `down()`: on PostgreSQL the transaction then waits three seconds for its lock and holds it thirty at most, on MySQL the session waits three seconds. An ALTER that cannot take its lock fails instead of stalling every query behind it, and running the migration again is the remedy. A published copy of such a migration calls it from the application's namespace, so it is part of the public API.

- **A regional locale the package does not ship reads the bundle of its language.** The package ships `en-GB`, `en-US`, `pt-PT` and `pt-BR`, and every other region, `de-AT` or `fr-CA`, went from the locale straight to `app.fallback_locale`, so its screens and mails rendered in the fallback language unless the host wired `Lang::determineLocalesUsing()`. The package now wraps the translation loader for the `email-magic-link` namespace, so a regional locale reads its language, a region nobody listed included, and the README no longer asks for that wiring. A bundle published for the region under `lang/vendor/email-magic-link/` wins over the language key by key, and the shipped regional bundles stay as they are. Every other namespace keeps Laravel's lookup.

### 🐛 Fixed

- **A held-back resend shows its wait once, and the line goes when the wait is over.** The WireKit request screen showed the wait twice, the field's error line standing still and a second line below it counting down, and when the wait ran out an empty line kept its place above the button. In both views the field's error line now carries the wait and counts it down, and when the wait is over it is taken away and the button moves up. A host that published the views publishes `request.blade.php`, `wirekit/request.blade.php` and `partials/resend-countdown.blade.php` again, together.

## [0.37.0] - 2026-10-20

### ✨ Added

- **The screens offer the ways forward after a link or a code was turned away.** The code form links to the sign-in form for a new code, and both forms of both view trees link to the application's own sign-in page when the new `ui.sign_in_url` names one. The redirect strategy flashes `MagicLinkRejection::SESSION_KEY` beside the refusal, the same for an unknown, an expired and a used credential, so a screen of its own can recognize a refusal without comparing the text of the message.

## [0.36.0] - 2026-10-18

### ✨ Added

- **The sign-in mail can name a tenant and greet the recipient by name.** `mail_identity` names a class implementing the new `MailIdentity` contract. The request that issues the credential asks it with the account for the application's name, which the link mail and the code mail use in their subject, introduction and sign-off, and for the line the mail opens with. An exception from it is reported, and the mail goes out under the bundled name and greeting. The mail that goes out stays `MagicLinkNotification`, so tests that assert on that class need no change. Without the setting the mail names `app.name` and opens with the bundled greeting, as before.

- **The WireKit screens can stand in a layout of the host's.** `ui.layout` names a Blade component of the application, and the request, confirmation and code screens render inside it, with the page's title handed over as `title` and the card as its slot. The application's frame, `<head>`, title and theme then apply to them, as on its other pages. A name that resolves to no component is dropped and logged at `warning`, and the screens keep their own layout. Without the setting nothing changes.

### 🔧 Changed

- **The documented WireKit floor is 2.68.0.** It is the oldest release this version supports, so `composer suggest` names it. The sign-in screens still render on an older WireKit, and the releases that made each part of them correct are listed beside the floor as before.

## [0.35.0] - 2026-10-17

### ✨ Added

- **The resend window and the retention of settled invitations can be set from the environment.** `EMAIL_MAGIC_LINK_RESEND_WINDOW_MINUTES` sets `resend.window.minutes`, and `EMAIL_MAGIC_LINK_INVITATION_RETAIN_ACCEPTED_DAYS` sets `invitations.retain_accepted_days`, where `0` deletes accepted and revoked invitations as soon as they settle. A value that is not a number, or lies below the smallest usable one, keeps the shipped value, and `email-magic-link:doctor` names it.

### 🐛 Fixed

- **A published migration no longer calls a class marked internal.** `EmailMagicLink\Support\TableLookup` resolves a table the way a query on the same connection does, and two migrations this package publishes call it: `add_scope_to_email_magic_link_invitations` and `index_the_purge_predicates`. Marked internal, it turned the analysis of a host that checks calls into internal code red over a file the host had only published. It is public API now.

- **`EMAIL_MAGIC_LINK_LOCK_BLOCK_SECONDS` and `EMAIL_MAGIC_LINK_LOCK_HOLD_SECONDS` are read like the other numbers of the configuration.** A value that is not a number, or is below 1, keeps the shipped one, and `email-magic-link:doctor` names it. Such a value used to stand in the configuration as written, and the issuance lock replaced it with its default without a word.

## [0.34.0] - 2026-10-16

Invitations can carry a scope, such as the tenant that sent them, so one tenant re-inviting an address no longer withdraws the invitation another tenant sent it. The two invitation contracts take the scope as a new last parameter, which breaks a class outside the package that implements one of them.

### ⚠️ Breaking

- **`InvitationStore::issue()` and `revoke()` and `InvitationIssuer::invite()` and `revoke()` take a last parameter, `?string $scope = null`.** A class outside the package that implements one of the two contracts needs the parameter in its signature, or PHP refuses the class. Calls are unaffected: the parameter is last and optional.

### ✨ Added

- **An invitation can carry a scope, such as the tenant that sent it.** `invite(..., scope: 'workspace-7')` supersedes only the open invitations of its own scope, so one tenant re-inviting an address no longer withdraws the invitation another tenant sent it, and `revoke(..., scope: ...)` withdraws only that scope's. The scope comes back as `AcceptedInvitation::$scope` and `IssuedInvitation::$scope`, and the acceptance view receives `$scope`. An invitation without a scope supersedes the unscoped ones only, and a revoke without one still withdraws every scope's, so an application that never names a scope behaves as before. A migration adds the nullable `scope` column, and a scope is stored once it has run.

## [0.33.2] - 2026-10-15

A security release for the rate limits, which now count an IPv6 host by its /64, together with the purge and the doctor finding their tables on a PostgreSQL connection with a schema per tenant.

### 🐛 Fixed

- **The purge and the doctor find their tables on a PostgreSQL connection with a schema per tenant.** With `search_path` set to `tenant, public` and the tables in `public`, Laravel's schema builder looks only in `current_schema()`, the tenant schema, while every query walks the whole path. `email-magic-link:purge` took the invitations table for absent and kept every expired invitation, and `email-magic-link:doctor` reported the user table of a guard as missing. Both now look a table up the way a query finds it, and so does the migration that indexes the purge predicates.

### 🔒 Security

- **An IPv6 host counts as one source on the rate limits.** Each limiter's per-source axis counted the raw address, and an ordinary IPv6 connection is a whole /64 that a host can send from at any address in it, so one host could multiply that axis at will and try many addresses or tokens. The axis now counts an IPv6 address by its /64, an IPv4 address as it is, and an IPv4 address written as IPv6 as that IPv4 address. A limiter redefined by the application with `RateLimiter::for()` keeps its own keys.

### 📚 Documentation

- **The WireKit suggestion says what the screens need.** Its last sentence told the Packagist page how the suite installs WireKit instead of what a consumer needs. The floor, 2.54 with the release behind each number, stays.

## [0.33.1] - 2026-10-05

### 🐛 Fixed

- **`email-magic-link:doctor` reads a remember token name of `null` as no column.** A user model whose `getRememberTokenName()` returns `null`, a common way to switch remember tokens off for a users table without the column, was told to add a column with no name, and PHP reported a deprecation on the way. The command now says what it already said for an empty name: a ticked "Stay signed in" keeps nobody signed in past the session.

### 📚 Documentation

- **`SECURITY.md` answers in words and says how to keep dependencies current.** The supported-versions table reads Yes and No instead of emoji codes. The section on dependency updates now says that this package declares version ranges rather than a lock file, so the versions in your application come from your own `composer.lock`: `composer update` keeps them current, and `composer audit` checks them against the known advisories.
- **`CONTRIBUTING.md` says where a pull request goes.** The public repository is a mirror of each release, so a pull request is not merged there: an accepted change is carried into the development repository and arrives with the next release. The quality bar runs there too, so the guide no longer lists commands that a clone of the mirror cannot run.

## [0.33.0] - 2026-10-04

### Added

- **The attempt ceiling, the three rate limits and the resend cap can be set from the environment.** `EMAIL_MAGIC_LINK_MAX_ATTEMPTS_PER_TOKEN`, `EMAIL_MAGIC_LINK_REQUEST_MAX` and `EMAIL_MAGIC_LINK_REQUEST_PER_MINUTES`, the same pair for `CONSUME` and `INVITATION_VIEW`, and `EMAIL_MAGIC_LINK_RESEND_MAX_SENDS`. Tightening one of them no longer means publishing the config file, which freezes every other default in it, including a security default a later release corrects. A value that is not a number, or is below 1, keeps the shipped value, so a typo cannot switch a limit off. A fraction above 1 counts by its whole part.
- **`email-magic-link:doctor` names an `EMAIL_MAGIC_LINK_*` number that is set and could not be used.** Such a value keeps the shipped one, so a typo cannot switch a limit off, and nothing said that it happened: `EMAIL_MAGIC_LINK_REQUEST_MAX=1O` ran with 5 while it read like 10. The doctor now lists each such variable with its value and the number the shipped config keeps instead, and says when a cached configuration let it read only the process environment. The ten numbers in the shipped config pass their variable's name to `EnvNumber::atLeastOne()` for this.
- **`revokeFor()` closes every open link and code of a person.** `EmailMagicLink::revokeFor($user)`, on `MagicLinkIssuer` and `TokenStore`, marks every open link and code of the user on a guard spent and returns how many were open. Call it when an account's address changes: a link sent to the old address would otherwise sign in until it expires.
- **"Stay signed in" can be offered on the sign-in screens.** With `remember.enabled` on (`EMAIL_MAGIC_LINK_REMEMBER`), the confirmation screen and the code form show an unchecked box, and a ticked one signs in with Laravel's remember cookie, through the two-factor handoff as `login.remember` too. The cookie lasts 400 days unless the guard sets `remember` in `config/auth.php`, and Laravel keeps the token in the user's `remember_token` column, so each guard's user table needs it. A refused code keeps the choice for the next try. The switch is off by default, and while it is off a posted `remember` field changes nothing; an accepted invitation never sets the cookie. The bundled views draw the box from a new `$offerRemember` variable, so a view you published earlier needs the checkbox added to offer it.
- **`email-magic-link:doctor` names a guard whose users cannot be remembered.** With `remember.enabled` on, it reads the user table of every guard the package signs in on and names one without the `remember_token` column, where a ticked "Stay signed in" fails the sign-in after the link or code is spent, and a user model that names no remember token column, where the box keeps nobody signed in. A guard whose provider is neither `eloquent` nor `database`, or whose table it cannot find or read, is named as not checked.
- **`email-magic-link:doctor` names a purge that nothing schedules.** With `prune.schedule` off, which is how the package ships, and no entry in the application's scheduler that runs `email-magic-link:purge`, no spent or expired token is ever deleted, and the doctor said nothing. It now names the case and both ways out. A purge run outside the scheduler, from a cron line or a job, is invisible to it.

### Changed

- **An unusable `EMAIL_MAGIC_LINK_TTL` keeps the shipped lifetime instead of stopping the boot.** Zero, a negative number or a fraction below one reached the entropy guard as a lifetime it refuses, and every request failed until the value was fixed. It now keeps 900, as an empty or mistyped value already did. `EMAIL_MAGIC_LINK_INVITATION_TTL` reads the same way: zero or a negative number gave invitations the one-minute floor and now keeps the shipped week. A lifetime of zero written into a published config file still stops the boot.
- **`TokenStore` and `MagicLinkIssuer` gain `revokeFor()`.** A class of your own that implements either contract has to add the method. The package's own implementations need nothing.

### Fixed

- **`email-magic-link:doctor` names an empty `app.fallback_locale`.** A blank `APP_FALLBACK_LOCALE` reaches the configuration as an empty string, and that leaves the translator without a fallback, so every visitor whose locale the package does not ship reads the keys instead of the texts. The check asked the translator about the empty locale, which it reads as the current one, and said nothing.
- **`email-magic-link:doctor` also names a lock store on your default connection when the package's tables live on another.** It reported the `database` store on PostgreSQL only on a connection the package's tables use. A transaction you open with `DB::transaction()` runs on the default connection, so with the models mapped to a connection of their own the store there aborted it all the same, and the doctor said nothing.
- **The entropy guardrail names the shortest code length that passes.** When the required keyspace was an exact power of the alphabet size, the refusal could advise one character more than needed: for an eight-character alphabet, eight attempts and a safety factor of 16,777,216 it said 10 where 9 passes. The check itself was exact, only the advice was off.
- **The exception for an invitation while the whole channel is off reads as a sentence.** It said that the whole email-magic-link channel "is (email-magic-link.enabled = false)", without the word "off".
- **The bundled Boost skill no longer overstates `revoke($email)`.** It said the call withdraws every open invitation for an address. It withdraws those on the default guard, and `revoke($email, 'admin')` reaches another one; the contracts reference is corrected the same way.
- **The bundled Boost skill counts the routes that spend a credential right.** It named two, both signed. The code endpoint is the third, and it carries no signature because the code is the secret it checks.
- **The README says where the sign-in eligibility gate is asked.** It said the gate is asked whenever a link is issued. The request form asks it before it issues anything and every redemption asks it again, while the Mint API takes the user you resolved; its page now says so.
- **The README names the method that sets a locale fallback.** It recommended `App::determineLocalesUsing()`, which does not exist; the method belongs to the translator, as `Lang::determineLocalesUsing()`. Its example is now a regional tag the package does not ship, `de-AT`, instead of `pt-BR`, which it does.
- **The documentation stops calling `MagicLinkAuthenticated` the whole audit signal.** It fires only for a login this package completes. A two-factor user's sign-in completes inside Fortify, which fires Laravel's `Login` but not this event, so an audit log that should cover those sign-ins also listens for `TwoFactorChallengeRequired` and `Login`.
- **The bundled Boost skill, `SECURITY.md` and the `laravel/fortify` suggestion describe which two-factor users are handed off.** They said a user with confirmed TOTP or confirmed two-factor authentication. The handoff follows Fortify's own verdict, which means confirmed TOTP with Fortify's `confirm` option on, as the config `fortify:install` publishes sets it, and a stored secret alone with it off.
- **The documentation says that a refused code takes the `invalid_response` strategy too.** A mistyped code is answered like a dead link, so with `view`, `abort` or `json`, or with `redirect_to` set, the person leaves the code form after a typo. The configuration page, its reference and the comment in the config file spoke only of a link and the sign-in form. The behavior is unchanged.
- **`email-magic-link:install` names the purge among the next steps.** Every request writes a token row, and spent and expired ones stay until the purge deletes them, so the table grows until one is scheduled. The installer said the package was ready without mentioning it. It now lists both ways, `prune.schedule` or scheduling `email-magic-link:purge` yourself, and the installation page has a section on it.
- **The documentation says that a delivery you queue yourself needs `ShouldBeEncrypted`.** A link, code or invitation URL you mint and hand to a queued mailable or job lands in the queue's payload, and Laravel's default queue is a table in the same database, `failed_jobs` included. The bundled notification is encrypted on the queue; the Mint API page, the invitations page, the security model and the Boost skill now say that your own delivery has to be too.
- **The documentation says that a lookup on another column needs an `email` attribute.** Every account a `UserLookup` returns is checked against the submitted address through its `email` attribute, so a model whose address lives in `email_address` was refused with the generic "sent" response and no mail. The configuration page, the contract reference, the Boost skill and the comment in the config file recommended a lookup of your own for custom columns without saying so; they now name the condition, and the reference shows the accessor that meets it.
- **`CONTRIBUTING.md` no longer points at a file the published repository does not have.** It sent package internals to a file that only the development repository carries; they belong on the documentation portal.
- **The documentation says where a two-factor user lands.** `routes.redirect_to` and `routes.intended` apply to a sign-in this package completes. A two-factor user finishes in Fortify's challenge, and Fortify redirects to the intended URL, else `fortify.redirects.login`, else `fortify.home`. The configuration page, its reference, the two-factor page and the Boost skill, which advised pointing `redirect_to` at a minted link's resource, now say so.

### Security

- **A throttled or CSRF-refused response of the package's routes now carries `Referrer-Policy: same-origin` and `X-Robots-Tag` as well.** Laravel sorts the middleware of a route by priority, and the CSRF check and a route's throttle are listed there while the two header middleware were not, so a 419 or a 429 was answered outside them and left without either header, including at the URLs whose path is the credential. Under a referrer policy you loosened, an error page of yours that loads a stylesheet from a CDN could pass that URL on. Both middleware now come first in the priority, and they wrap every middleware of the package's routes.

## [0.32.0] - 2026-10-03

### Added

- **`email-magic-link:doctor` names a lock store that cannot serve a transaction on PostgreSQL.** The `database` cache store takes its lock with an `INSERT` and, when the key is taken, an `UPDATE` on the same connection, and PostgreSQL aborts a transaction at the failed `INSERT`. An `invite()` or `issueLink()` called within `DB::transaction()` on that connection fails at once with SQLSTATE `25P02` while another issue for the same address holds the lock, instead of waiting for it, and the transaction cannot go on. The doctor reports that combination, and the configuration guide shows the fix: a second connection named in the store's `lock_connection`. It also reports a lock store that is not defined.
- **`email-magic-link:doctor` names a fallback locale the package has no strings for.** Laravel tries the requested locale and then `app.fallback_locale`, nothing in between. When the package ships neither, every text of the screens and the mail renders as its key, and the doctor now says so.
- **`ui.heading_size` sets the size of the main heading on the WireKit screens.** The heading stays a level-one heading, which WireKit draws at `2xl`; a host whose own forms use smaller headings can now match them, for example with `'xl'`. Without the key the screens render exactly as before. WireKit checks the value: an unknown size is logged and drawn at its fallback size.

### Fixed

- **A very large `prune.chunk` no longer makes every purge fail.** The purge deletes each chunk with a statement that binds every id, and a database refuses a prepared statement past its parameter ceiling: 65,535 on PostgreSQL and MySQL, 32,766 in SQLite's default build. With a chunk above that and as many expired rows, every run failed at the same statement and the table kept growing. The chunk is now held to 30,000.
- **On MySQL, the loser of two concurrent claims of one link is reported as already consumed.** The reason travels in `MagicLinkConsumptionFailed`. The claim reads the link once before it tries to spend it, and under MySQL's default REPEATABLE READ that read fixes what the rest of the transaction sees: when a second click spent the link in between, the failure was classified from the old view, where the link still looked unspent, and came out as `ClaimFailure::NotFound`, the reason an invented token gets. The classification now reads the row as last committed. PostgreSQL already reported `AlreadyConsumed`.
- **On MySQL, a running purge no longer makes sign-ins and new links wait.** At the default REPEATABLE READ, InnoDB locks the index gaps a locking read scans as well as the rows it returns, and each purge chunk's select held the `expires_at` and `consumed_at` indexes to their ends: every claim of a link or code and every new link or invitation waited until the chunk committed. Each chunk now runs at READ COMMITTED, where it locks only the rows it deletes. A server that writes its binary log as statements keeps the default level, because InnoDB refuses writes at READ COMMITTED there, and so does a purge called inside a transaction of your own. The purge still never waits on a row somebody else holds. PostgreSQL is unchanged.
- **`invite()` no longer revokes an address's live invitation when it cannot build the new link.** Writing an invitation revokes the one the address held, and the link was built only afterwards. With the invitation route missing, as after a route cache made while invitations were off, the old invitation was revoked, the new one never sent, and the new token's plaintext passed through the URL generator into the error report. The issuer now asks for the route before it writes anything and throws `InvitationsMisconfiguredException`, which names the route cache as the usual cause.
- **A code alphabet with both cases no longer gets capitals from the phone keyboard.** The plain code field asked for capitals (`autocapitalize="characters"`) on every alphabet that is not all digits, while the server folds case only for an alphabet written in one case. With a mixed alphabet the keyboard's capitals were wrong characters, and every such attempt counted toward the lockout. The field now asks for capitals only where the server folds to them and leaves the case alone otherwise.
- **`email-magic-link:doctor` gives the address of the section its link-origin advice names.** It referred to "The host in the emailed link" without saying where that heading is; it now prints the link into the security model.
- **A blank `app.name` no longer puts English into a translated mail.** The mail called the application "this application" when `app.name` was empty, so a German mail read "Bei this application anmelden". It now uses the host of `app.url`, and `localhost` when that has none either. The heading and the title of the sign-in screens, which showed no name at all in that case, use the same one.
- **Brazilian Portuguese is Brazilian.** The `pt-BR` and `pt_BR` bundles served the European base catalog ("Introduza", "Enviámos"); they now carry their own strings ("Digite", "Enviamos"). One French message also used a straight apostrophe where every other one uses the typographic one.
- **The plain request form no longer points a screen reader at an error it left out.** While a resend was held back, the email field still named the error paragraph in `aria-describedby`, although the countdown had replaced that paragraph. The field now names it only while the paragraph is on the page.

### Security

- **Pages at a URL that carries a token no longer depend on your referrer policy.** The confirmation and invitation pages live at a URL whose path is the credential, and under a loosened policy a stylesheet from a CDN (`ui.styles`) or a link to another site receives that URL: `unsafe-url` sends it always, `no-referrer-when-downgrade` on every HTTPS request. Every response of the package's routes now sets `Referrer-Policy: same-origin`, and both bundled layouts repeat it in a meta tag before anything the page loads. Requests to your own origin keep the header, so `redirect()->back()` works as before.
- **Every parameter that receives a token, a code, a passphrase or the signing key is marked `#[\SensitiveParameter]`.** PHP then replaces its value in a stack trace, so an exception thrown below one of these methods no longer carries the credential into an error report or a log. Frames of the framework the package calls into are outside its reach and still show what they were given.

### Documentation

- **The documentation no longer promises a sign-in request that cannot be timed.** The installation page said the request endpoint "returns in constant time", and the controller's own description said the caller "can never observe" whether an account exists, while the security model already declined to claim a constant-time endpoint. Measured in-process over 1,000 interleaved requests per address on PostgreSQL 18 and MySQL 8.0 with the `database` queue, a known address answers about 1.4 ms later than an unknown one, and a wrong code for an address with a live code 1.3 to 2.1 ms later. All three now say so, and name what bounds it: the resend guard counts every request for an address before any lookup, five an hour by default.
- **The configuration page names the keys that are read only once.** The routes, the scheduled purge and `fortify.mode` are read at boot. A queue worker runs every job in one application, so the issuance lock, the keys tokens are hashed with and the classes named for the swappable collaborators keep the values of the first job that builds them. Under Octane every request builds them anew, so a value your middleware sets reaches them.
- **The purge guide says what Telescope costs a large purge.** Telescope keeps an entry for every statement until the command ends: over 100,000 expired tokens that was 255 entries, about 1.3 MB more peak memory and 3.3 s instead of 2.0 s. For a first purge over millions of rows, run the command with `TELESCOPE_ENABLED=false`.
- **The two-factor pages name the two settings that turn the handoff off.** The security model, the README and the JSON page said that no path signs a two-factor user in without the second factor. Setting `fortify.mode` or `fortify.respect_two_factor` to `false` does exactly that, by your decision, and the pages now say so. The JSON page also says what `redirect` holds when Fortify's views are off, and that it is left out when neither challenge route exists.
- **Several statements now match the code.** The README and the installation page named no runtime dependency beside the framework, while the package requires `nesbot/carbon` and `symfony/http-foundation`. The README asked for Fortify `^1.0` where the package is proven on `^1.39`, and its database badge now names the versions the suite runs on. The purge guide promised a schedule name `schedule:list` never shows, the configuration reference called a purge daily whose frequency is configurable, and the contract reference counted eleven interfaces of twelve.

## [0.31.0] - 2026-09-26

### Changed

- **The code boxes are centered by WireKit's own prop, and the WireKit floor for the screens moves to 2.54.** The layout centered the row of boxes with a `justify-content` rule written over `otp-input`'s internal `role="group"` markup, because the component took no prop for it; the 0.29.0 entry said the rule would go once WireKit offered one. WireKit 2.54 did, as `justify`, and the one-time-code screen now passes `justify="center"` while the layout reaches into the component nowhere. The suggestion and `require-dev` name 2.54 accordingly; on 2.53 the prop is ignored and the boxes sit at the left edge of the card.
- **An earlier release note claimed a framework limit that does not exist.** The entry that added the umbrella publish tag said `--tag` took one group name at a time and there was no way to publish everything. `vendor:publish --tag` accepts several tags, and `--provider` publishes every group of a provider; the `email-magic-link` tag is a convenience, one name instead of four that a later group joins by itself.
- **An earlier release note named the wrong tools and the wrong count for the purge's query log.** The entry that switched the log off said the command issues one statement per chunk and that the log is on "under Telescope, a debugbar, or any host that enables it". Each chunk is two statements, a locking select and a delete that binds every id of the chunk. Telescope and Debugbar record queries through the `QueryExecuted` event and never turn the log on, so they were never affected; a host that calls `enableQueryLog()` in a scheduled context was.
- **An earlier release note overstated what the purge indexes buy.** The 0.25.0 entry for the index migration said the purge plan drops "from a sequential scan at 35.8 ms to a bitmap scan over both indexes at 0.62 ms". The two readings came from differently warmed caches, and from a statement the purge no longer runs. Measured again on the chunk the purge sends today, a locking select ordered by id, with both sides warm: the index changes nothing while most rows qualify, makes a chunk about eight times faster when 1% qualify, and a steady-state purge about twenty-four times; the migration's docblock carries the table.
- **An earlier release note named a method that does not exist.** The entry about the raw address in a limiter key said the case is visible only on a host calling `RateLimiter::shouldHashKeys(false)`. Neither the `RateLimiter` class nor its facade has that method; the switch is `Illuminate\Routing\Middleware\ThrottleRequests::shouldHashKeys(false)`. A host checking whether it was affected should search for that call.
- **The Packagist page links the documentation and names the publisher.** `composer.json` carries `support.docs`, pointing at the portal where the documentation lives, and an `authors` entry; before, the page offered neither. The description now says what the Fortify handoff does, that a user with two-factor authentication reaches the challenge before any session exists, instead of calling it correct.
- **The scheduled purge carries a description and no separate name.** An earlier release note said the entry got "a name and a description"; for a scheduled command Laravel has one label, and `name()` sets the same description, so the second call won. The provider now sets the description alone. `schedule:list` shows what it showed before.
- **An expired or tampered sign-in link gets the configured refusal and fires `MagicLinkConsumptionFailed`.** The signature on a link expires together with its token, so the `signed` middleware answered the most common failure there is, an expired link, with Laravel's bare `403 Invalid signature.` before this package ran: no way back to a new link, no event for a host that counts failures, and a different answer from a spent link with a valid signature. Both link routes now check the signature themselves and fold a failure into the same refusal every dead token gets. The event reports `ClaimFailure::Expired` for an expired signature and `ClaimFailure::NotFound` for one that never held. A JSON client that posted a bare token used to receive the framework's `403` without an `error` key; it now receives the `422` with `"error": "invalid_or_expired"` every other dead token gets.
- **The WireKit screens no longer send their layout notes to the browser.** The explanations inside the inline `<style>` block are Blade comments now, so they stay in the view file and every page is a little smaller. The declarations are unchanged.
- **The installation page states the database floor.** Both purges claim rows with `FOR UPDATE SKIP LOCKED`, so the package needs PostgreSQL 10+ or MySQL 8.0.1+, while Laravel itself also installs on MySQL 5.7. It is tested on PostgreSQL 18 and MySQL 8.4.

### Fixed

- **The WireKit screens hand the CSP nonce to your own stylesheets too.** The layout gave the nonce to WireKit's tags, to Livewire and to its inline style, and not to the `ui.styles` links or the Vite tags that supply the utility classes the components render with. Under a nonce-based policy those were rejected and the screens rendered without your styles, with nothing logged. The `ui.styles` links now carry the nonce, and Vite is handed it when it has none of its own; a nonce you already set through `Vite::useCspNonce()` stands.
- **`email-magic-link:doctor` says what a missing CSP nonce breaks.** With no nonce source it warned that "the bundled inline script would be blocked". The resend countdown has been a same-origin file since 0.22.0 and needs a nonce only under a `strict-dynamic` policy; what a strict policy does block without one is the inline stylesheet both layouts carry, so the screens render unstyled. The line says that now, and the `ScriptNonce` contract and the `ui.script_nonce` comment in the config list the tags the nonce is for.
- **With the whole channel switched off, `invite()` names the switch that is off.** `InvitationsDisabledException` told the host to set `email-magic-link.invitations.enabled` to true, also when that key was already true and `email-magic-link.enabled` was the one set to false. It now says the channel is off and names that key. The exception class is unchanged, so a host catching it keeps working.
- **A mistyped `invitations.handler` says that the class does not exist.** The boot guard and the container binding answered a class name that resolves to nothing with the contract message, "[App\Handler] must implement [InvitationHandler]", which sends the reader looking for a missing interface on a class that is not there. Both now say the configured class does not exist and name the key; a class that exists and does not implement the contract still gets the contract message.
- **Under Octane, the package reads the configuration a request sets.** Octane swaps a copy of the config repository in for every request, and the package's configuration kept the instance it was built with at boot: a value set during a request never reached it, and with no `guard` configured, `issueLink()` used the boot-time default guard rather than the one `Auth::shouldUse()` had switched to. It now reads the repository in force.
- **`email-magic-link:purge` keeps no query log on an invitation model with a connection of its own.** The command switches the query log off while it runs, because it issues two statements per chunk. It did so only on the token model's connection, so a host that maps the invitation model onto another connection kept logging every invitation chunk. Both connections are switched off for the run and restored afterwards.
- **An expiry past January 2038 works on MySQL and MariaDB.** `expires_at` was a MySQL `TIMESTAMP`, which ends at 2038-01-19 03:14:07 UTC: an invitation or a token expiring later failed to be issued under strict mode, and without it was stored as a zero date and expired at once. A new migration makes both columns `DATETIME`, which reaches the year 9999. Run `php artisan migrate` after upgrading. PostgreSQL and SQLite are not affected, and on them the migration does nothing.
- **An hourly purge that was killed no longer skips the rest of the day.** The scheduled purge takes a lock so a long run cannot stack, and a process killed by a memory or time limit never releases it. The lock held for a day, so an hourly purge skipped the next twenty-three runs without an error or a log line. It now lapses within one interval: 55 minutes for an hourly purge, 23 hours for a daily one, six days for a weekly or monthly one.
- **`email-magic-link:install` no longer reports a config it did not write.** `vendor:publish` keeps an existing `config/email-magic-link.php` unless it is forced, and the command still printed "Published". It now says the file was kept and points at `--force` and at `email-magic-link:doctor`, which lists the keys the published file is missing.
- **The sign-in mail says how often a multi-use link works, and the confirmation page no longer calls it single-use.** Both said "can be used once" whatever `max_uses` or `issueLink(maxUses: n)` allowed, and that is the risky direction: whoever reads it treats the mail as spent after signing in and forwards it, while it still opens the account until it expires. The mail now reads "can be used 3 times" for such a link, in all bundled languages, and the confirmation page drops the sentence. `MagicLinkNotification` takes the number of uses as a new fifth constructor argument, which defaults to 1.
- **A two-factor account can sign in by magic link from an SPA with Fortify's views off.** Fortify registers its GET challenge page only when its views are on, and its documentation tells single-page applications to turn them off. The JSON answer was built from the browser redirect to that page, so on exactly the setup the JSON contract is for, the sign-in failed with a 500 after the handoff had started, and every attempt spent a link. The JSON answer now resolves the challenge itself: the configured page when it exists, otherwise `two-factor.login.store`, the URI the code is posted to. When neither exists, `redirect` is left out, as in Fortify's own answer.
- **A host that migrates its own copy of the tables keeps the scheduled purge.** `ignoreMigrations()` is what a host calls when it renames its published migrations, and such a host has the tables. The provider read the same call as "the tables were declined" and dropped the purge that `prune.schedule` asked for, with no log and no doctor line, so the token table grew without bound. `ignoreMigrations(tablesExist: true)` now says the tables exist and keeps the entry; a bare `ignoreMigrations()` still leaves it out, because a nightly command against missing tables would fail every night. `email-magic-link:doctor` reports a schedule that was asked for and left out, and the install instructions name the argument.
- **`email-magic-link:purge` clears settled invitations after invitations were switched off again.** The migrations create the invitations table on every install, but the purge only touched it while `invitations.enabled` was true. A host that used invitations and turned them off kept every accepted, revoked and expired invitation, each with its address in the clear, for good, and `retain_accepted_days` held only while the feature was on. The purge now runs whenever the table exists. Its second output line still appears only when invitations are on or something was deleted.
- **An empty `EMAIL_MAGIC_LINK_TTL` or `EMAIL_MAGIC_LINK_INVITATION_TTL` falls back to the default instead of becoming 0.** The config file cast both with `(int)`, and `env()` returns a variable that is set but empty as `""`, which casts to 0. A line left empty from an `.env` template therefore gave links a lifetime of 0, and the entropy guard refused to boot on every request, naming a value nobody had set; for invitations it meant expiry after the one-minute floor. The config now passes the raw value on, and the package reads anything that is not a number as the default, 900 and 604800 seconds. A published config keeps the old cast until those two lines are copied over.
- **Rolling back the index migration by one step keeps the invitation indexes.** The migration that indexes the purge predicates skips the two invitation indexes, because the table's own migration creates them, but its `down()` dropped them anyway. After `migrate:rollback --step=1` the invitations table was left without the indexes its purge filters on, while its own migration still counted as run. `down()` now removes only the `consumed_at` index it created.
- **The two-factor handoff hands Fortify the primary key.** Fortify stores `login.id` as the model's primary key and its challenge reads it back with `find()`. The handoff wrote `getAuthIdentifier()` instead, the same value only while a user model names no other identifier column; a model identified by a UUID or another column beside its numeric key got a challenge that found no account, or a different one, and could not sign in by link.
- **`ui.html_class` drops a no-break or zero-width space around the class.** The value was trimmed of ASCII whitespace only, and HTML splits classes at ASCII whitespace only, so a `dark` copied in with a no-break space became a class that WireKit's `.dark` never matched, and the screens stayed light without a word.
- **The Portuguese invitation message keeps its catalog's form of address.** European Portuguese (`pt-PT`) addresses the reader informally everywhere else, and this one line used the formal form; the base `pt` catalog, also served for `pt-BR`, mixed an informal pronoun into a formal sentence. Both now read consistently, and `pt` asks whoever sent the invitation without a gendered pronoun.

### Security

- **A lookup a host binds in the container is gated like the configured one.** The sign-in eligibility gate and the address check wrapped only the lookup named in `user_lookup`. A host that followed "bind your own" and bound `UserLookup` in its own service provider replaced the binding whole, gate included, so an account the eligibility contract refused was still mailed a link, and the address check that keeps a look-alike from receiving one fell away with it. Both now wrap whatever the binding resolves; redemption refused such an account already.
- **Wrong passphrases spend a passphrase-gated link, the way wrong codes spend a code.** A passphrase guards a link that reached the wrong hands, and it is a secret a person chose, yet wrong passphrases were bounded only by the consume rate limiter, for the whole lifetime of the link. They are now counted, and after `max_attempts_per_token` wrong ones the link is spent, all its remaining uses included. The response stays the same generic refusal.
- **Wrong codes are counted through the configured token model.** The count of wrong codes is what spends a code after `max_attempts_per_token`, and it was the one statement of the token store that named its table by hand. A token model mapped in `email-magic-link.models` with a table of its own had every other query follow it there while the counter looked at `magic_link_tokens`: each wrong guess was a 500 when that table was gone, and when it was still there the count read as 0 and the lockout never came, leaving only the rate limiter to bound guessing. The counter now goes through the configured model, its table, its connection and its global scopes.
- **A lock store that cannot lock fails the same way for every address.** A code is issued under a lock, and the request endpoint takes it only for an address that resolves to an account. With `lock_store` on a store that cannot lock, the refusal therefore happened only for known addresses: a 500 against the redirect an unknown address gets, which told a caller which accounts exist. In code mode the store is now checked before the lookup, so the misconfiguration answers every address alike. Link mode takes no lock and is unaffected.
- **A queued event listener no longer tells a known address from an unknown one.** Every event carries the request, and a request cannot be serialized, so a host listener that implements `ShouldQueue`, the ordinary way to write an audit log, made the dispatch throw before any queue saw it. The request endpoint dispatches only for an address that resolves to an account, so a known address got a 500 and an unknown one the redirect, and sign-in was broken for every account on top of it. The events now serialize without the request, which a queued listener finds as `null`; the `request` property is typed `?Request` accordingly, and a synchronous listener still receives it. An exception thrown by a listener on that branch of the request endpoint is reported and no longer changes the response.
- **An empty `EMAIL_MAGIC_LINK_FORTIFY` or `EMAIL_MAGIC_LINK_RESEND` no longer switches a protection off.** `env()` returns a variable that is set but empty as `""`, and that read as false: a line left empty from an `.env` template turned off the two-factor handoff, so accounts with a confirmed second factor signed in by link alone, or turned off the resend flood guard. Both now read an empty or blank value as not set, and keep `'auto'` and `true`. A readable `false`, `0` or `off` still switches them off. A published config keeps the old `resend.enabled` line and its old reading; copy the new line from the package's config.
- **An invitation signs in only a user of its own guard.** A session keeps only the user's identifier and resolves it through the guard's own provider on every later request. When an invitation handler returned a model of a different provider, for example the documented example's `User` on a guard backed by an `Admin` model, the invited person became whichever account of that provider carried the same id. The acceptance now checks the returned user against the guard's provider, as the Mint API does before it issues, and a mismatch fails with an `InvitationsMisconfiguredException` that names the guard. The acceptance rolls back with it, so the invitation stays open until the handler is fixed.
- **Closing a guard closes its invitations, and they can still be revoked.** Removing a guard from `email-magic-link.guards` stopped links and codes at once, because redemption re-checks the list, but every open invitation on that guard kept signing its recipient in there for its whole lifetime, seven days by default. The acceptance screen now refuses such an invitation, and posting it withdraws the invitation instead of accepting it, reported through `InvitationRejected` as `ClaimFailure::Revoked`. `InvitationIssuer::revoke()` no longer refuses a guard that has left the list: revoking closes something and opens nothing, and it used to leave the operator no way to withdraw the invitations of the guard they had just closed. A guard nothing was issued on now revokes nothing instead of throwing `UnknownGuardException`.
- **The entropy guardrail checks the code settings in link mode too.** The mode decides what the request endpoint sends, but `issueCode()` and the code route exist in every mode, so a link-mode install that mailed codes by another channel could boot with a four-digit numeric code and five attempts, and even with a one-character alphabet and no attempt cap. The check now runs whatever the mode. An install that never changed the code settings is unaffected; one that set them below the guardrail in link mode now fails to boot with the message that names the key to fix.
- **A link or code now goes to the address the account states, and an account resolves only for its own address.** Until now the credential was mailed to the string that was typed, and that string is only as equal to the account's address as the database finds it. MySQL's default collations ignore accents, so `victim@exämple.com` found the account stored as `victim@example.com`, and the mailer delivered to `victim@xn--exmple-cua.com`: a different domain that anyone can register. Whoever owned that look-alike received a working link or code for the account, and the code screen, which looks the account up again by what is typed there, signed them in. Two changes close it. The mail goes to the account's own mail route, or its `email` attribute when it declares none, the way Laravel's password reset does. And every lookup, including one you bind yourself, now resolves an account only when its stored address, trimmed and lowercased, is exactly the typed address, trimmed and lowercased; anything else is answered like an unknown address. An account whose lookup returns no readable `email` attribute can no longer be checked and resolves to nothing.
- **The queued sign-in mail is encrypted on the queue.** A token is stored only as an HMAC so that somebody who can read the database cannot sign in with it, but the mail carrying the plaintext link or code was queued in the clear, and Laravel's default queue is a table in that same database. Until a worker picked it up, the credential sat readable in `jobs`, and a job that failed kept it in `failed_jobs` for good. `MagicLinkNotification` now implements `ShouldBeEncrypted`, so the payload is encrypted with the application key. A notification you configure has to extend it and inherits the marker. Jobs queued before the upgrade are unaffected and still deliver.

## [0.30.0] - 2026-09-22

### Added

- **The package's models are replaceable.** Map `MagicLinkToken` or `Invitation` to your own subclass in the new `email-magic-link.models` config key, and the package uses that class on every path: every query, every row it writes, and the connection a claim runs on. A class that does not exist, or does not extend the package class, is ignored in favor of the package class. `MagicLinkToken::model()` and `MagicLinkToken::resolve()` give your own code the same answer.

### Changed

- **A configured invitation view that does not exist now fails with a message naming `email-magic-link.invitations.view`.** The acceptance screen is yours, so whether it resolves can only be known when it is about to render, and until now the failure there was the view factory's generic `View [...] not found.`, which names a view rather than the setting that chose it. It is an `InvitationsMisconfiguredException` now, like the boot-time checks on the same settings. It is thrown only for a live invitation: a dead one is refused before the view is looked up, exactly as before.
- **`MagicLinkConfig::view()` declares the three screens it resolves, `request`, `confirm` and `code`, and returns a `view-string`.** Nothing changes at runtime; a static analyzer can now check the names on both sides of the call.

## [0.29.0] - 2026-09-19

### Added

- **An account can be refused a session without the refusal becoming an oracle.** The new `SignInEligibility` contract answers one question — may this account sign in to this guard right now — and what suspended, dormant or deleted-in-grace mean stays the application's business. It is consulted at **both** ends of the flow, and the second one is the point: gating issuance alone leaves a window as wide as a link's lifetime, because a link handed out a minute before an account was suspended is still a valid credential afterwards and nothing looks the address up when it comes back. On issuance a refused account resolves to nothing, so the endpoint answers for it exactly as it answers for an address nobody ever registered, down to the response bytes — a distinguishable refusal would let a caller send one link and learn both that the account exists and that it is suspended. On redemption the token is spent either way, the fail-closed direction the guard-allowlist check beside it already takes, and the refusal is reported as the new `ClaimFailure::Ineligible` rather than folded into `NotFound`: the HTTP response stays generic, so the event is the only place a host can tell a suspended account holding a valid link from ordinary noise. The gate sits on the resolved `UserLookup` rather than in the two controllers that call it, so a host binding its own lookup is covered too and a third caller added later inherits it instead of forgetting it. Invitation acceptance is deliberately outside the gate: it runs through your own `InvitationHandler`, which is the thing deciding what the account becomes, and asking whether it may sign in during the request that puts it into service would be asking you to contradict yourself. **Nothing changes for an install that says nothing** — the default allows every account that exists, because the package cannot know which column on your user model means suspended, and a default that guessed would either find nothing and lull or find the wrong thing and lock people out of an application that never asked for the feature.

### Changed

- **Two packages the shipped code imports directly are now declared in `require`: `nesbot/carbon` and `symfony/http-foundation`.** They were reached only through `laravel/framework`'s own dependency tree, so nothing about resolution changes -- the lockfile holds 197 packages before and after, and no consumer installs anything new. What changes is who promises their version: an undeclared import is one Composer may resolve below what this code calls, and the failure then surfaces as a missing method in a class this manifest never names. Each floor is the **base of its major** -- `^3.0` and `^7.0 || ^8.0` -- rather than the tighter constraint `laravel/framework` happens to carry today, because a floor decides who may install this package and a later minor would shut out an application the code runs on perfectly well. `Carbon\CarbonInterface` and `Symfony\Component\HttpFoundation\Response` predate both bases by several majors.
- **The code boxes group themselves now, and the WireKit floor moves to 2.53.** The one-time-code screen used to lay its boxes out with a grid written over WireKit's own `role="group"` markup, because `otp-input` wrapped wherever the width ran out: on the card an eight-character code broke 6+2 on a desktop and 5+3 on a 375px phone, at no boundary the code has, which reads as a rendering fault to somebody copying it out of an email. WireKit 2.53 takes a `group` prop whose groups do not break inside, so a row that fits stays one row and one that does not breaks where the code itself has a boundary. The result is the same at every width that was measured — eight boxes are one row at 1280px and 4+4 at 375px and 320px, six are one row and 3+3 — and it now moves with the component instead of reaching over its markup. **Two things did not change and are worth naming.** The card still widens for a long code, because how wide this package's card may grow is a decision about the screen around the component rather than about the component; that width is half a rem larger than before, since WireKit separates groups with a wider gap than it separates boxes and the row is correspondingly wider. And one declaration still reaches in — `justify-content: center`, because the boxes would otherwise sit against the left edge of a card whose every other element is centered, and `otp-input` takes no prop for it while its attribute bag lands on the outer wrapper rather than on that row. Reported upstream; it goes when that lands.
- **The dev toolchain carries `laravel/mcp` and `laravel/boost`.** They sit in `require-dev`, so nothing a consumer installs, calls or configures changes, and a Renovate rule keeps their constraints following each release. `laravel/ai` was briefly there too and is a `suggest` instead: it is only ever called by a judge-backed eval, this package writes none, and it requires `aws/aws-sdk-php` for a provider nothing here calls — 67 MB and 3512 files in every checkout and every CI lane. Still nothing a consumer installs either way; the entry is corrected rather than followed by a second one, because both movements land in the same unreleased section and a reader should not have to net them out.

## [0.28.0] - 2026-09-14

### Added

- **The WireKit screens can render in a dark host's scheme.** WireKit switches its tokens to the dark scheme under a `dark` class on the `<html>` element, and the package's layout rendered that element without a class, so a host with dark sign-in screens sent people from a dark login to a light magic-link screen. The new `ui.html_class` puts a class on the layout's `<html>` element: set it to `dark` and the screens follow. It defaults to `null`, which renders no attribute, so nothing changes for an install that says nothing.

### Fixed

- **A one-time code keeps to one row on a desktop and splits evenly on a phone.** WireKit's code field wraps its boxes wherever the width runs out, so on the 24rem card an eight-character code broke 6+2 on a desktop and 5+3 on a 375-pixel phone, and a six-character code 5+1, at no boundary the code has. The code screen now lays the boxes out as a grid: one row while it fits, with the card widening for a long code, and an even split below that, such as 4+4 or 3+3. Measured in Blink and WebKit. A layout you published keeps the old behavior until you publish it again.

## [0.27.1] - 2026-09-13

### Fixed

- **With `ui.header_view` and `ui.footer_view` set, the header, the card and the footer stay together.** The body is a grid at least a viewport tall, and with the slots it has three rows; a grid stretches its rows unless told otherwise and centers each item inside its own, so the wordmark sat 237px above the card and the footer 237px below it on a 1728x1117 desktop, 146px on a phone. Measured in headless Chrome on both layouts; the body now sets `align-content: center`, and both gaps measure 0. Reported from a consumer's screenshots of v0.27.0.
- **The WireKit screens load the kit's fonts.** `@wirekitStyles` delivers the tokens, `--font-wk-sans` among them, and not the stylesheet that loads the family; only `<x-wirekit::fonts />` renders that, and the layout did not call it. The screens fell back to the system font while every other page of the host stood in its configured kit font. The layout now renders the component with the page's CSP nonce. The component's `nonce` prop arrived in WireKit 2.31.0.

## [0.27.0] - 2026-09-12

### Added

- **Two layout slots, `ui.header_view` and `ui.footer_view`**, rendered above and below the card on every screen this package draws. Both are null by default, so an install that says nothing renders exactly as before. They exist for the confirm screen: that is where a person decides, out of an e-mail, whether to sign in here, and it was the only screen of the flow with no wordmark and no language switcher -- because this package draws it and knows neither, while every other screen of a host application has both. A screen whose whole purpose is a trust decision is the worst one to strip of the marks that earn it. The only way out before was `vendor:publish` and a fork of the layout, which means carrying every later improvement to it by hand or losing it silently. Slots rather than a per-screen `view` override on purpose: an override hands over the form, the CSRF field and the token handling as well, so a security-shaped surface becomes the consumer's to maintain for the sake of a wordmark. A name that resolves to no view is dropped and logged at `warning` rather than thrown -- this renders on the sign-in path, where a typo would lock everyone out instead of spoiling one screen.

## [0.26.3] - 2026-09-09

### Fixed

- The configuration page introduced the block with "by default an invalid or expired link
  redirects" and then showed `'via' => 'view'` underneath it. The default is `redirect`.
  Copied as-is that turns the answer to an invalid link from a 302 into a 403, and nothing
  looks wrong, because both work.
- The event reference counted seven events against eight, and six `ClaimFailure` cases
  against seven. The missing case is `Revoked` -- the one the same page calls "the one
  refusal worth alerting on". Both tables were complete; only the numbers were wrong.
- `email-magic-link:purge` was described as taking no options while the cleanup guide hands
  out a scheduler line with `--isolated`. It declares none of its own and implements
  `Isolatable`, which is where the option comes from; both pages now say so.

## [0.26.2] - 2026-09-08

### Fixed

- **Every boolean switch now reads the spellings an operator actually types, and an unreadable value falls back to the value this package declared rather than to `false`.** `env()` converts exactly `"true"` and `"false"`; every other spelling arrives as a string, and a non-empty string is true. So `EMAIL_MAGIC_LINK_ENABLED=off` put the string `"off"` into the config array, which every `if` read as ON — nothing thrown, nothing logged. It survived casual checking because whoever verifies a switch types `0`, and `0` happens to work for the unrelated reason that PHP calls the string `"0"` falsy. The three env-backed switches — `EMAIL_MAGIC_LINK_ENABLED`, `EMAIL_MAGIC_LINK_RESEND` and `EMAIL_MAGIC_LINK_INVITATIONS_ENABLED` — now decide in the config file itself, so a host reading `config('email-magic-link.enabled')` directly gets a real boolean rather than whatever was typed.

The second half is the sharper one and reaches further than the first. `MagicLinkConfig` already coerced these values, so reading them through the package was correct all along — but it answered `false` for anything it could not parse. A typo therefore did not fail, it turned the switch off. Four of the seven settings that go through it declare `true`, among them `enabled`, which gates an authentication path, and `fortify.respect_two_factor`, which decides whether a second factor is honored. Both now answer with their declared default when the value is unreadable, on the reasoning that the right response to "I cannot read this" is what the package promised, never "off".

The empty string stays a documented false rather than becoming a fourth special case: `filter_var` groups it with `"0"`, `"off"` and `"no"`, and on a switch gating authentication that direction is loud — nobody can sign in — instead of quietly leaving a path open.

## [0.26.1] - 2026-09-05

### Fixed

- **The `pushery/wirekit` suggestion no longer promises a tested range that was never tested.** It said the sign-in screens were developed and tested against 2.26 and up, while the development requirement pins `^2.45` — a constraint that cannot install 2.26, so nothing below that pin had ever been exercised. What the screens actually need is unchanged and still stated: the alphabet prop arrived in WireKit 2.22 and the case-folding validation pattern in 2.26, and those are checkable facts about WireKit itself rather than claims about how this package is tested. The text now points at the development requirement as the authority for what is genuinely proven, instead of repeating a version number that goes stale the moment that pin moves. The suggestion is part of what the package publishes and is shown on its Packagist page, so this was a public claim — one a consumer on an older WireKit would have read as coverage they did not have.

## [0.26.0] - 2026-09-05

### Security

- **The request endpoint no longer waits out a contended issuance, because the wait was the answer.** The status half of this closed already: a second request for the same address stopped answering `500` and started answering like every other one. The timing half stayed open and was the wider of the two. The issuance lock is taken only for an address that resolves to a user — an unknown one never reaches the issuer — so the time a request spent queueing for it was not merely correlated with account existence, it *was* account existence, read off a stopwatch. Measured on the endpoint with a one-second budget: 827 ms for a known contended address against 12 ms for an unknown one, and five times that at the shipped default of five seconds. Nobody had to wait for contention to happen, either; two simultaneous requests for one address produce it.

The request path gives up at once now instead of queueing. That is safe rather than merely cheaper, and the reason is the one the code beside it already gave: the request holding the lock is the one sending the credential, which is as true at `t=0` as at `t=5s`, so the response was already correct without the wait.

**Programmatic issuers are unchanged.** They keep the configured `lock_block_seconds`, because their caller asked for a credential and wants one, and no response shape of theirs depends on how long it took. The `TokenStore` contract is untouched, so a host that implements it needs no change at all.

### Fixed

- **The WireKit one-time-code screen loads with the caret in the first box.** It was the only sign-in screen in the set loading with focus on `<body>`, and it stayed that way because the component discarded the `autofocus` attribute — writing it at the call site did nothing. Seven screens carrying it correctly are what made the odd one out invisible, so the assertion is now stated over the whole set rather than over the screen that was broken. WireKit 2.45.0 gives the component a prop, and it renders a plain HTML attribute rather than calling `focus()`: that matters here, because these screens exist to work under a policy that never lets Alpine start. The WireKit dev floor moves to `^2.45` with it.

- **A contended sign-in no longer answers differently than a miss.** The lock a second request waits on could time out, and the exception became a `500`. It can only ever be raised for an address that resolves to a user, because an unknown address never reaches the issuer — so sending two requests at once and reading the status code told you whether an account existed, on the one endpoint whose whole design is to answer identically either way. It now falls through to the ordinary response, which stays true rather than becoming a polite fiction: the request holding the lock is the one sending the credential. The new `RequestRefusal::IssuanceContended` is how you see it happening, since the response cannot say.

- **The resend guard failed OPEN on the `null` cache store.** `null` implements the lock contract and hands out a lock that succeeds every time, so the interface check passed and the guard evaluated its window under a lock that excluded nothing — unlimited mail per address, quietly. Two sentences in the documentation said the opposite; both are corrected with what actually happens.

- **A consumer that adopts the invitations tables LATER now gets the indexes the purge needs.** The index migration is recorded while those tables are absent — correctly, it has nothing to do — and never runs again, so a host that declines them and adopts them later got neither `accepted_at` nor `revoked_at` indexed. The create-table migration carries them now, and the index migration guards per index rather than per table. That guard also survives a run killed between two `CREATE INDEX` statements on MySQL, which has no transactional DDL and left the retry dying on a duplicate key name with no migrations row to roll back.

- **The purge never waits on a row lock.** It claims each chunk with `SELECT … FOR UPDATE SKIP LOCKED`, so a row another transaction is holding is skipped and collected next run. A statement that never waits cannot take part in a deadlock — which matters because accepting an invitation runs your handler inside the transaction holding that row, so the other side of the cycle is not the package's to order.

- **The rate limiter no longer puts the raw address in a key.** Visible only on a host calling `RateLimiter::shouldHashKeys(false)`, after which the raw key is what reaches the cache. The same class already hashed the token and said so; the address, which identifies more, went through as typed. The IP deliberately still does not: it is not the subject, it is in every access log already, and an operator reading a limiter key needs to recognize a hostile source.

- **The resend countdown no longer moves the submit button when it ends.** Clearing its own text collapsed the paragraph between the field and the button, moving the button 24px up at the moment the person was reaching for it. Layout-shift scores never saw it — 0.015 and 0.002, both far under the threshold — because the problem is a mis-click, not a metric.

- **The purge command holds no query log.** It is the one place here that issues an unbounded number of statements, one per chunk, and the log is an array that only grows. Off by default, so a stock installation never paid for it; on under Telescope, a debugbar, or any host that enables it in a scheduled context. The command restores whatever it found.

- **The issuance lock now actually locks on every store it accepts, and holds long enough to cover the work it protects.** Three defects, each of which left the lock present and serializing nothing — which is worse than not having it, because it reads as protection.

The lock's lifetime was derived from how long a competitor was willing to wait. A database transaction slower than that wait released the lock underneath itself: a second writer walked in, and the first never learned, because the release is a compare-and-swap whose failure is discarded. Two live credentials for one address, with nothing in the log. Shortening the wait to fail fast under load made it worse, not better. The two are separate settings now.

A cache store can also implement the lock contract and hand out a lock that always succeeds — the `null` driver does exactly that. The package refused a store with no lock support and accepted one whose locks do nothing. It now refuses both, and says which it found.

And issuance takes its lock from `lock_store`, a new setting beside `resend.store`. Pointing only `resend.store` at a lockable store — which is what the configuration reference tells you to do — fixed the resend guard and left issuance throwing on every request for a known address.

### Changed

- **`APP_KEY` rotation is documented where it is decided.** The invitations page still said a rotation invalidates every open invitation immediately. Since 0.25.0 it does not, as long as the outgoing key is retired into `app.previous_keys` rather than dropped — and if you are rotating because a key leaked, dropping it is the point. Both halves are now on the page.

- **The JSON API contract lists the `403` a bare-token post now gets.** That response comes from the framework, so it carries a `message` and no `error` key, and a client that branches on `error` unconditionally lands in an undefined case. The page says so and shows the signed URL to post to instead.
## [0.25.0] - 2026-09-04

### Added

- **A migration that indexes the columns the purge filters on.** Both purges are a
  disjunction, and PostgreSQL will only reach for an index on one when every arm is
  covered. The `expires_at` index alone left the other arms bare, so the purge always
  planned a full scan. Measured on PostgreSQL 18 over 200,000 rows: with a small slice of
  the table expiring — a seven-day invitation lifetime and a daily purge — the plan drops
  from a sequential scan at 35.8 ms to a bitmap scan over both indexes at 0.62 ms. With
  almost everything expiring, which is what fifteen-minute sign-in links produce, the
  planner ignores the indexes and is right to.

  It runs by itself if you use the bundled migrations. If you published them, publish
  again to pick this one up. The invitations table is optional and the migration skips it
  when it isn't there.

### Fixed

- **Durations read correctly at one: "Please wait 1 second", not "1 seconds".** The resend
  wait and the two expiry lines in the sign-in mail interpolated a number into a fixed
  plural, in every bundled language. The countdown made it visible for a whole second on
  its way down, every time somebody hit the resend hold-back.

  The three strings are pipe-form now and go through `trans_choice`; the countdown's markup
  carries both forms so the client tick chooses as it renders. French counts zero with the
  singular and every other bundled language counts it with the plural, and the strings say
  so rather than sharing one range that would be wrong somewhere.

  A published copy of the language files keeps working: a string with no pipe in it is
  returned as-is, so nothing breaks before you adopt the new wording.

- **Rotating `APP_KEY` no longer invalidates links and invitations that are already out.**
  Laravel supports retiring a key gently: the new one signs, the ones listed in
  `app.previous_keys` still verify. This package honored that list for its link signatures
  and not for its token hashes — and the hash is what finds the row. A fifteen-minute
  sign-in link barely noticed. An invitation lives seven days by default, so a rotation
  silently killed every open one, each answered with the same generic refusal an unknown
  token gets, with nothing to tell the operator or the invited person why.

  Retired keys are now tried when looking a token up. They are never used to write one, so
  rows created after a rotation depend on the new key alone and dropping the old key from
  the list is what finally retires it. An application with no `previous_keys` — nearly all
  of them — behaves exactly as before and pays for no extra query.

- **Two invitations issued for one address at the same moment could both stay live on
  PostgreSQL, and so could two sign-in codes for one user.** Issuing supersedes: one live
  invitation per address and guard, one live code per user and guard. Both were written as
  an insert and a supersede, in the order that is safe on MySQL — the second writer waits on
  the first writer's uncommitted row. PostgreSQL gives no such wait. Under its default
  isolation the second writer simply cannot see the first writer's uncommitted row and has
  nothing to block on, so it supersedes nothing and both survive. The address is then holding
  two working credentials where the package promises one, and revoking by reissuing does not
  revoke.

  Issuing is now serialized per address (or user) and guard with a short cache lock, which
  works the same on every engine. It is the same mechanism the resend guard already uses, so
  the requirement is not new: the cache store must support atomic locks, as it already had to
  for resend throttling. Links are unaffected and take no lock — several live links for one
  user are allowed by design, so there is nothing to serialize.

### Changed

- **Redeeming a magic link or an invitation now requires the signature the emailed link
  carries.** The `POST` that consumes a token and the `POST` that accepts an invitation
  verify the same signature as the `GET` that leads to them; both share a URI, so the
  confirmation page simply posts back to the URL it was reached at. Until now the signature
  bound only the page you looked at, while the step that actually spent the credential
  accepted a bare token from anywhere.

  It matters on a deployment whose web server answers any host. A request carrying a forged
  `Host` header makes the application mail a link pointing at the attacker; the victim opens
  it, and the attacker reads the token out of the path. The `GET` was already refused at the
  real application, because the signature named the forged host — but the `POST` was not
  asked, so the bare token signed the attacker in as the victim. Now it is refused there too.

  **If you publish the views, render `$action` as the package hands it to you.** A form that
  rebuilds its target with `route('email-magic-link.consume', ['token' => $token])` drops the
  signature and the request is answered with 403. The same applies to anything that posts the
  flow programmatically: use the signed URL — `IssuedLink::$url` when you mint links yourself
  — instead of assembling one from the bare token. Nothing else changes, and an application
  using the bundled views needs no edit at all.

## [0.24.1] - 2026-09-04

### Fixed

- **The package requires `laravel/framework ^13.0` again, as it did before 0.24.0.** 0.24.0
  raised the floor to `^13.23` because the test harness cannot install anything lower; that
  turned a gap in the test proof into a lockout for every application on Laravel 13.0 to
  13.22, which was never the intent. Laravel 13 is supported as a whole. Every framework
  method the package calls exists in 13.0.0; the suite itself runs on 13.23 and up.

## [0.24.0] - 2026-09-04

### Added

- **`email-magic-link:doctor` reports where the host of an emailed link comes from.** Laravel
  builds every URL from a forced origin when one is set and from the request's `Host` header
  otherwise, and on a server that answers any host a forged header lands in the email. The
  command names which of the three the application is on: a forced origin, hosts restricted by
  the `TrustHosts` middleware, or the request as it came in -- and only the last needs
  attention. The security model page explains the two remedies.

- **Every response on the package's routes carries `X-Robots-Tag: noindex, nofollow`.** The
  bundled layouts have said so in a meta tag all along, but the host's invitation acceptance
  view, a host-supplied invalid view, a custom responder and the countdown script never render
  those layouts. The header covers what the body cannot, and it is attached outside the
  `routes.middleware` key so an override cannot drop it.

- **`MagicLinkRequestRefused` fires when the request endpoint refuses to issue anything:**
  the captcha failed, or the resend guard held the address back (cooldown or rolling cap,
  with the decision that says how long). The consume side always reported its failures
  through `MagicLinkConsumptionFailed`; the request side had no counterpart, so a flood
  against the request form — unknown addresses included — was invisible to a host's
  alerting. The response stays generic. The framework's own `throttle:` limiter answers
  429 before the controller runs and carries no event; the events page says what to
  listen to for that one.

- **`php artisan about` shows an `Email Magic Link` section:** whether the package is
  enabled, the delivery mode, the state of the Fortify bridge and whether invitations are on.
  Registered before the master switch, so a disabled package shows as disabled rather than
  not at all.

### Changed

- **An invalid or expired link rendered as a view now answers with `abort_status` (403 by
  default) instead of 200.** Every other strategy already answered with an error status; the
  `view` strategy alone rendered the refusal as a success, which a link checker, an HTTP cache
  and a crawler all read as one -- on the invitation page, at a URL that carries the token.
  The same key governs both the `abort` and the `view` strategy now.

- **The page title separator is `»` rather than `·`**, so the sign-in tab reads like the rest
  of an application that follows the same convention: `Sign in » Acme`.

- **On the code screen a wrong code is reported on the code field.** The generic failure was
  keyed on `email` for every form, so the code screen marked the (correct, prefilled) email
  address as invalid and left the code boxes untouched; screen readers were told the wrong
  field was wrong. The response stays byte-identical for an unknown address and a wrong code.

- **The purge deletes in chunks (`prune.chunk`, 1000 rows by default), and the command is
  `Isolatable`.** One unbounded `DELETE` over months of rows held every row lock until commit
  and stalled the sign-ins running beside it; `--isolated` now refuses a second copy while
  one runs, for hosts that schedule the command themselves. The self-registered schedule
  entry carries a name and a description, so `schedule:list` reads.

- **The token models hide their hashes when serialized.** `passphrase_hash` is a bcrypt of a
  human-chosen secret, and the models are exposed on public value objects.

- **The package requires `laravel/framework ^13.23`.** The previous floor, `^13.0`, was a
  promise no test could keep: the development toolchain cannot install anything below
  13.23, so versions 13.0 to 13.22 were declared and never exercised. The new floor is the
  lowest version the suite actually runs on.

- **A click on a revoked or superseded invitation is reported as `ClaimFailure::Revoked`, not as
  `AlreadyConsumed`.** The two were folded together, so a host alerting on "somebody used a
  link an administrator withdrew" -- the one refusal that is a signal rather than noise --
  could not tell it from a re-click on an accepted one. The visitor still sees the generic
  refusal. A `match` over `ClaimFailure` without a default arm now has one more case to name.

- **After requesting a code, the address reaches the code screen through the session, not
  the query string.** `/magic-link/code?email=…` put every address into access logs, proxy
  logs, browser history and the `Referer` of every asset the screen loads; the retry path
  already avoided that. The code form no longer reads `?email=` at all, so a crafted link
  cannot prefill a stranger's address either.

### Fixed

- **A table prefix on the database connection broke every claim.** The migrations, the
  models and the query builder all honor a connection's `prefix`, so on a prefixed
  connection the tables were created and written as `app_magic_link_tokens`. The one
  statement that spends a link, a code or an invitation spelled the table name as a
  literal in raw SQL and ran against a table that did not exist: links and codes were sent,
  and every click and every code entry ended in a database error. The table name is now
  built through the connection's grammar, prefix and quoting included.

- **Building a link for another host erased the origin and scheme the application had
  forced.** `issueLink()` and `invite()` accept a `baseUrl` for a tenant domain. To sign
  against it, the generator forced that origin on the application's shared URL generator
  and then "restored" it by forcing null -- which is a reset, not a restore. An application
  that forces `https` behind a TLS-terminating proxy, or pins its origin, lost both the
  moment one tenant link was minted, and every URL generated afterwards in that process
  came out against the raw request: `http://` on an https host, signed URLs that fail on
  arrival, and under a queue worker or Octane for every later request too. Tenant links
  are now signed on a generator of their own, and the shared one is never written to.

- **The sign-in mail was rendered in the queue worker's language, not the requester's.** The
  notification is queued, and a worker renders it later under its own locale unless the
  request's travels with it; nothing set it. Every application that switches the locale per
  request and runs a queue worker sent the magic-link and code mails in the default language
  -- and a synchronous queue, the usual development setup, never showed it. The request's
  locale is now carried on the notification, which is the first place the sender looks.

- **Two pages ahead of a claim still read from the replica.** On a deployment with separate
  read and write connections, the confirm page asks whether a link wants a passphrase and the
  invitation page asks whether the invitation is live -- each in a request of its own, after
  the one that wrote the row. Both lookups went to the read connection, so while the replica
  lagged, a passphrase-gated link rendered without its passphrase field and then failed on
  submit, and a fresh, valid invitation was refused. The earlier fix that pinned the claim
  itself to the primary did not cover these two readers; they are pinned now.

- **A user with two-factor authentication enabled could sign in with a magic link and no
  second factor, on any application where Fortify's `confirm` option is off.** Fortify's
  shipped configuration registers the feature without that option, and then its own verdict
  for "has two-factor enabled" is a stored secret alone; `two_factor_confirmed_at` is never
  written. The handoff re-derived the verdict from that column, so it challenged nobody on
  those applications while Fortify's password login challenged everyone. The handoff now
  asks Fortify's own `hasEnabledTwoFactorAuthentication()`, so the magic link challenges
  exactly the users the password form challenges: with `confirm` on, a secret and a
  confirmation, which still keeps a user mid-setup out of the challenge; with `confirm`
  off, a secret alone.

- **Publishing the migrations and running `migrate` failed on a fresh database.** The
  published copies get a fresh date prefix, so by name they were four other migrations for
  the same tables, and the bundled files were still loaded beside them: the first `CREATE`
  succeeded and the second died with "table already exists", a message that names the table
  and not the cause. Once a published `*_create_magic_link_tokens_table.php` exists the
  package no longer loads its bundled copies. A host that renames the published file says so
  with `EmailMagicLinkServiceProvider::ignoreMigrations()`, which the installer and the
  documentation now name.

- **The WireKit screens had no level-one heading.** The kit's heading component defaults to
  level two, and the three views passed no level, so a person navigating by headings landed
  on nothing at level one -- on the sign-in pages, where nobody knows the layout yet. The
  plain Blade screens always had an `h1`; the WireKit ones now do too.

- **The document's `lang` attribute named the requested locale even when the page spoke the
  fallback language.** On a locale the package has no bundle for, the strings fall back to
  English while `lang` still said, say, `ja`, which sends a screen reader to the wrong voice.
  The attribute now names the language the page actually renders in.

- **A refused sign-in no longer writes the passphrase, or the acceptance form's password
  fields, into the session.** The redirect after a refusal flashes the input so the form can
  re-prefill; it excluded the one-time code and kept everything else, so a wrong passphrase
  and, on the invitation form, `password` and `password_confirmation` landed in the session
  store in the clear. Only the email and the guard are flashed now, as an allowlist.
- **An array where the passphrase should be is treated as no passphrase.** `passphrase[]=a`
  used to be a server error before the claim ran.

- **The plain Blade button was 4.2:1 on the browser's default accent color and the error
  text 2.55:1 in the dark scheme.** The button now paints `CanvasText` on `Canvas` (21:1
  light, 17:1 dark) and the error color switches with the scheme (8.1:1 on the dark canvas).
- **Plain Blade errors are associated with their field.** The field carries `aria-invalid`
  and `aria-describedby` pointing at the message, so a screen reader that lands in the
  autofocused field after a failed submit hears why. The code field also gets a numeric
  keyboard for a digit-only alphabet, and capitals without spell-check for a letter one.
- **The resend hold-back is one message, not two, and the button stays reachable.** The
  request form showed a static "Please wait 30 seconds" beside a timer counting down, and
  the static copy outlived the timer. Only the countdown renders now, inside the form and
  before the button; the button is `aria-disabled` with the countdown as its description
  rather than removed from the tab order, and it is released when the wait ends.

- **The delivery-channel choice survives a failed submit.** A person who picked the one-time
  code, mistyped the address and corrected it received a magic link: the radios never read
  the previous choice back. Both render paths keep it now.
- **The WireKit layout no longer overrides the kit's `color-scheme`.** WireKit declares its
  own since 2.29.0; the layout's `light dark` won and painted native widgets dark on a page
  whose tokens stayed light.

- **`invalid_response.abort_status` is bounded to an error status.** A value outside 400
  to 599 falls back to 403; before, 200 made the refusal a success and 0 or 999 a server
  error the moment it was rendered.
- **`link_ttl` and `code_ttl` follow the same integer rule as `ttl`.** A float was truncated
  by the one and rejected by the other; both now accept an integer or a numeric string and
  nothing else.
- **`fortify.mode` accepts every boolean spelling the other switches accept.** `0`, `off`
  and `no` disable the bridge; they used to leave it in `auto`, the one value the setting was
  written to leave.

- **A link or code whose guard has since been removed from `guards` no longer signs in.** The
  guard was validated only when the token was issued, so an operator closing magic-link
  sign-in on a guard still had every outstanding link honored for its lifetime.

- **The regional bundles answer to the ISO 15897 spelling too.** Laravel's documentation
  prescribes `pt_BR`, `pt_PT`, `en_GB` and `en_US`; the package shipped the hyphenated
  directories only, and an application on the documented spelling silently fell back to
  its fallback locale. Both spellings resolve now.

- **A cache store that cannot hand out the resend lock in time now holds the request back
  instead of answering with a server error.** The guard's lock timeout was never handled, so
  a stalled Redis or a database under contention turned the request endpoint into a 500.

- **The plain Blade passphrase field was unstyled** — the browser default, 153×21 px at
  13 px, beside a 16 px email field, and small enough that iOS zooms on focus. It now
  shares the input rule. On touch pointers the plain screens gain the same 44 px floors
  the WireKit path has (inputs, button, radio rows), the sign-in link on the invalid page
  is a button rather than an 18 px text link, and both layouts size the body with `dvh`
  so iOS Safari centers the card in the visible viewport.

- **`RateLimits::define()` registers the named limiters on the container's `RateLimiter`, not
  on the facade's cached copy.** The documented repair for a per-tenant cache swap --
  `forgetInstance()` then `define()` -- only worked when the host also cleared the facade,
  which nothing said. Without that, the limiters landed on the discarded object while the
  throttle middleware received the new, empty one, and every throttled route answered
  `500 Rate limiter [email-magic-link:request] is not defined.`

- **Every address is normalized the same way, and the normalization strips what `trim()`
  leaves in place.** Lookups, limiter keys and resend keys all lowercased and trimmed by hand
  in five places; they now share one helper built on `Str::trim()`, so a pasted address
  carrying a no-break space, a zero-width space or a byte-order mark keys the same bucket
  as the address typed by hand.

- **A link token that matches nothing costs one statement, not three.** The claim ran its
  atomic `UPDATE` and a third `SELECT` for a hash the first `SELECT` had already proved
  absent -- the path every scanner takes.

- **`InvitationAccepted` implements `ShouldDispatchAfterCommit`.** Its docblock promised
  "after the transaction commits", and the dispatch site kept that promise for the package's
  own transaction only; under a transaction the host opened around the request -- a
  transactional middleware, a test -- listeners ran before the commit. The interface makes the
  promise hold in both cases and costs nothing when no transaction is open.

- **The sign-in mail greets and signs off from the package's own catalog** (`mail_greeting`,
  `mail_salutation`, shipped in every bundled locale). The frame around the body -- `Hello!`,
  `Regards,` -- came from the host's JSON catalog, which most non-English hosts never
  translated, so a German body sat between English lines in a document that declared itself
  German.

### Documentation

- The translations page said WireKit ships only German and used French as its example of a
  locale to copy the English catalog for; WireKit has shipped French, Spanish, Italian, Dutch
  and Portuguese since 2.27.0, and following the page overwrote them with English. The page now
  lists the shipped set and uses a locale neither package ships as its example.
- The response strategies for an invalid link carry their HTTP status in the configuration
  guide, and the security model page explains where the host in an emailed link comes from.

- The Boost skill now covers invitations, the multi-tenancy limiter re-definition and the
  countdown route; the route tables list the countdown script; the contract reference has
  the three invitation contracts and says how the shipped lookup compares addresses; the
  configuration reference has an Invitations section and the deep-merge rule is on the
  configuration guide; the events page's example runs as pasted and warns against logging a
  request URL that is a token; the token-cleanup and multi-tenancy guides say what the
  scheduled purge cannot do under tenancy and how to give it a heartbeat; the WireKit page
  names Livewire's CSP build as the lever; the resend-guard page says the state is a cache
  entry; the landing page states the browser support; CONTRIBUTING names Pest 5, the MySQL
  suite and what CI really runs; and the changelog carries compare links for every version.

## [0.23.0] - 2026-08-27

### Added

- **`RateLimits::define()` registers every limiter this package names, and can be called
  again at any time.** An application that binds a cache per tenant has to discard Laravel's
  `RateLimiter` singleton so it is rebuilt against the current cache — and every named
  limiter goes with it. Applications re-register their own afterwards; this package's could
  not be re-registered at all, because the only code that knew which name went with which
  closure was a private method that had already run at boot.

  The result was a `MissingRateLimiterException` and a `500` on the first request to a
  package route after a tenant switch, on the sign-in and invitation paths — the ones a
  person needs in order to get in at all.

  Copying the individual `RateLimiter::for()` calls into the application is not the same
  fix. The limits would still come from here, but the wiring would not, and a limiter added
  in a later release would go missing silently. Calling `define()` picks that one up without
  the application changing a line. See "Running under multi-tenancy" in the documentation,
  which also covers the routes' middleware default.

### Changed

- **The bundled WireKit screens now pass the alert's color as `intent`, which is the name
  the component actually documents.** They had been passing `variant`, which WireKit's own
  prop block calls a back-compat alias and resolves as `$intent ?? $variant`.

  Nothing renders differently — measured rather than assumed: for `danger` and for `success`
  alike, the two spellings produce an identical class list. The change is about what happens
  when the alias goes. It is the first thing a major release drops, and it would break inside
  views the application does not own, in every installation at once. The only repair
  available then is to publish the views, which is the thing an application spends effort
  getting rid of later.

  Only the three alert tags moved. The word cannot be swept: on most WireKit components
  `variant` is the canonical name for a different axis entirely, and replacing it there
  deletes the property the component reads.

## [0.22.0] - 2026-08-23

### Changed

- **The resend countdown's script is now a same-origin file rather than an inline block.**
  Inline, it needed a Content-Security-Policy nonce under any strict policy — and an
  application whose policy issues no nonces had nothing it could pass through, so for those
  hosts the countdown could not be made to run at all. Served from
  `/magic-link/resend-countdown.js`, a plain `script-src 'self'` accepts it with no nonce and
  no configuration.

  It still carries the nonce when the application has one, and that is not redundancy: a
  policy built on `'strict-dynamic'` ignores `'self'`, so there the nonce remains the only
  thing that grants the tag.

  No build step, no npm, no publishable assets and no `dist/` — the source is a constant in
  `EmailMagicLink\Support\ResendCountdownScript`, so it is present the moment the package is
  installed rather than the moment a host remembers to publish something. The URL carries a
  digest of that source, which is what makes its immutable cache header honest: change the
  script and the URL changes with it.

  The tag is `defer`, so it no longer blocks the parse of the sign-in screen. Its response
  is cached `private`, not `public`: the route runs inside your route middleware group, so
  it leaves with the session and XSRF cookies attached like every other page, and a shared
  cache that stores a response together with its `Set-Cookie` headers can hand one
  visitor's session cookie to the next. The browser cache is where the benefit is anyway.

- **The plain layout's inline stylesheet now carries the CSP nonce too.** The WireKit
  layout has nonced its `<style>` block since the CSP work landed; the plain one had been
  left out. The consequence is not subtle: under a strict policy that block is blocked, and
  that block is the entire styling of the bundled screens — the sign-in page arrives
  completely unstyled. The countdown script degrades politely when it is blocked. This does
  not. Hosts without a policy render byte-identically.

  The stylesheet stays **inline** rather than moving to a file the way the countdown script
  did, and that is now a measured decision rather than an inherited default: the whole
  sign-in screen fits inside one initial congestion window, so it paints in a single round
  trip. A stylesheet in a file would cost a second, render-blocking round trip on a page
  that is entirely above the fold. A test holds that threshold, so growing past it is a
  notice rather than a silent regression.

- **Looking at an invitation no longer spends the budget for accepting one.** The page that
  displays an invitation was the only `GET` in the package carrying a throttle, and it drew
  on the `consume` limiter — the same budget as the three routes that actually spend a
  credential. Reloading the page therefore cost a real sign-in attempt, and because the
  per-IP half of that limiter is shared, behind one egress address (an office, a carrier's
  CGNAT, a school) one person reloading could lock another out.

  It now has its own limiter, `limiters.invitation_view`
  (`email-magic-link:invitation-view`), with its own `limits.invitation_view` default of 30
  per minute — higher than `consume` because it guards a page load rather than a credential
  being spent. The route stays throttled: unlike the sign-in confirmation it is not behind
  `signed`, so its answer tells an unauthenticated caller whether a token exists.

  Nothing to do on upgrade. Hosts that redefine the package limiters with
  `RateLimiter::for()` can leave the new one alone and get the bundled definition; hosts
  that want the old behavior can point `limiters.invitation_view` at their consume limiter.

### Fixed

- **A base URL without a scheme produced a link without one.** `issueLink()` and `invite()`
  take an optional `baseUrl` so a link can be built for another host. Passed a bare host —
  `tenant.example.com` or `//tenant.example.com` — the generator forced a root URL that
  carried no scheme of its own, and the root then decided: the link came out as
  `tenant.example.com/magic-link/verify/...`, absolute nowhere.

  That string goes in an email, and mail clients disagree about it — some make a link, some
  make none, some make a relative one. For an invitation it is the difference between working
  and the invited person never getting in.

  A schemeless base URL is now completed with the scheme the application itself is served
  over, which is the one completion that invents nothing the host has not already stated. A
  base URL that carries its own scheme is untouched, including a tenant on https while the
  app runs on http. The signature is still computed over the final URL, so the completed link
  verifies where it points.

## [0.21.0] - 2026-08-21

### Added

- **Invitation tokens — the storage half.** A magic link signs in somebody who already
  exists; an invitation puts an account into service for an address that may have no
  account at all. The two cannot share a table: every sign-in row is bound to an indexed,
  NOT NULL `user_id`, and widening that column would mean altering a populated table in
  every application that already installed this package.

  So invitations get their own table, `email_magic_link_invitations`, with their own store
  behind the `EmailMagicLink\Contracts\InvitationStore` contract. The separation also
  removes a filter someone could forget: the sign-in store narrows on `channel = 'link'`,
  and here there is no shared table to narrow, so an invitation token cannot reach the
  sign-in path even in principle.

  What the store guarantees: the plaintext is never stored, only a keyed hash; issuing
  again supersedes the previous invitation for the same address and guard, so re-inviting
  never leaves two working links behind; looking at an invitation consumes nothing; and
  claiming one is a single conditional UPDATE, so two concurrent claims cannot both
  succeed.

  The `EmailMagicLink\Contracts\InvitationIssuer` contract mints one and hands back the
  signed URL, and `EmailMagicLink\Contracts\InvitationHandler` is where you say what
  accepting one MEANS — setting a password, creating membership, granting the roles the
  inviter chose. Return an authenticatable from it and the package signs that user in
  through the same path a magic link uses; return null and the invitation is accepted
  without a session.

  Turning invitations on requires both a handler and an acceptance view, and the package
  refuses to boot without them rather than failing at the moment an invited person clicks
  their link. No acceptance screen ships with it: one carrying a password field would put
  credential handling inside a package that deliberately handles none.

  `email-magic-link:purge` clears settled invitations along with expired tokens, so there
  is no second command to schedule. The line only appears when invitations are on.

  Two routes carry the acceptance, and the package owns both. The GET is inert — it
  verifies the signature, checks the invitation, and only then renders your view — so an
  email security scanner following the link cannot burn it, and a dead invitation is
  refused *before* the recipient is asked for anything. Only the POST spends it, and it
  runs the claim and your handler in one transaction: if your handler throws, the
  acceptance rolls back and the link still works.

  Every dead invitation gets the same answer, byte for byte: unknown, expired, already
  accepted, revoked, tampered signature. The reason reaches your application through the
  `InvitationRejected` event and goes nowhere else — anything more specific in the
  response would answer "was this ever a real link".

  The `invitations` config block defaults to `enabled => false`, so nothing changes for an
  existing installation.

### Fixed

- **A magic link could be reported as unknown on a deployment with a read connection.**
  `claimLink()` now runs in a transaction, so every statement it issues uses the write
  connection.

  `Connection::getReadPdo()` returns the read connection unless a transaction is open,
  `sticky` is set after an earlier write, or the application forced read-on-write. Claiming
  a link satisfied none of those — it is usually the first database work of the request — so
  all four of its statements went to the replica: both lookups, the failure classification,
  and, on PostgreSQL, the atomic claim itself, which is the one driver that reaches
  `select()` rather than `update()`.

  The lookups are the quieter half and the likelier one to be seen: a link issued moments
  ago may not have replicated yet, so a valid link is rejected as unknown — intermittently,
  and only under replication lag. One-time codes were never affected; `claimCode()` has
  always run in a transaction.

  Nothing changes for a single-connection deployment, which is the default.

- **An application that sets `Date::use(CarbonImmutable::class)` could not mint at all.**
  `issueLink()` and `issueCode()` are now typed against `Carbon\CarbonInterface`, as is
  `MagicLinkToken::isExpired()`.

  The reach was wider than the signatures suggest. Eloquent's `datetime` cast resolves
  through the `Date` facade on every return path, so under that setting `$token->expires_at`
  is itself a `CarbonImmutable` — and this package fed exactly that value into `IssuedLink`
  and `IssuedCode`, which required the mutable `Illuminate\Support\Carbon`. The `TypeError`
  was therefore raised inside the package on a call that passes no date at all, not at the
  edge where a caller hands one in. Both entry points were unusable, not merely awkward.

  No class type could ever have covered both cases: `CarbonImmutable` does not extend
  `Illuminate\Support\Carbon`, and the two branches part further down still, at `DateTime`
  and `DateTimeImmutable`. `CarbonInterface` is the only surface that spans them, and both
  implement it.

  **What you get back has not changed.** Without `Date::use()` these values are the mutable
  `Illuminate\Support\Carbon` they have always been; a test pins that alongside the
  immutable case.

  Two consequences worth knowing before you upgrade:

  - **Type your own parameters against `CarbonInterface`.** Runtime behavior is unchanged,
    but code that passes `IssuedLink::$expiresAt` into a parameter typed as
    `Illuminate\Support\Carbon` will be flagged by your own static analysis, because the
    property is now declared wider than that.
  - **If you extend `MagicLinkToken` and override `isExpired()`**, widen your parameter to
    `?CarbonInterface` in the same upgrade. PHP forbids narrowing an inherited parameter, so
    an override still typed `?Carbon` is a fatal error at class-load time.

## [0.20.2] - 2026-08-18

### Changed

- **Development only — nothing changes for an application that installs this package.**
  The `test:coverage`, `mutate` and `mutate:detect` composer scripts now pass
  `-d pcov.directory=.`, so `config/` and `database/` are measured when contributors run them.

## [0.20.1] - 2026-08-04

### Fixed

- **The CSP story on the WireKit screens ended one line early.** The layout resolved a
  nonce and handed it to `@wirekitStyles` and `@wirekitScripts` — and then called
  `@livewireScripts` with no argument. Livewire falls back to `Vite::cspNonce()` when
  it is called bare, which is a **different source** than this package's `ScriptNonce`
  contract, so an application that resolves its nonce through us and not through Vite
  served a nonced WireKit tag beside a bare Livewire one.

  Under a policy built on `'strict-dynamic'` the nonce is the only thing that grants a
  tag, so that one was blocked — and a blocked script raises no error and renders no
  message. Alpine never booted, and the screen looked like a styling bug rather than a
  policy rejection. This is the same failure shape as the missing countdown nonce in
  0.20.0, one layer further down.

  `@livewireScripts(['nonce' => $emlNonce])` now carries it. Passing `null` is
  byte-identical to passing nothing, so an application without a policy renders exactly
  as before.

### Changed

- **The WireKit screens now state the version they actually need.** `pushery/wirekit`
  was suggested without a floor, which read as "any 2.x will do". Two of them do not:
  the one-time-code field needs the `alphabet` prop (WireKit 2.22) to accept a
  non-numeric code at all, and its case-folding validation pattern (WireKit 2.26) to
  accept that code in lower case on a page where scripting is unavailable. On an older
  WireKit the boxed field renders a digits-only pattern and silently refuses the code
  this package issues.

- **A one-time code typed in lower case is now accepted by the browser too.** With
  WireKit 2.26 the field's validation pattern carries both cases whenever the alphabet
  is single-case — like the shipped default — so the lower-case normalization no longer
  depends on the field's JavaScript running. It was previously refused by the browser's
  own constraint validation on exactly the strict-CSP page where that JavaScript cannot
  run. Nothing to change in your application; the documentation no longer carries the
  restriction.

## [0.20.0] - 2026-08-03

### Fixed

- **The CSP nonce is found again.** `AutoScriptNonce` looked for a global `csp_nonce()`
  function. That function was introduced in spatie/laravel-csp 2.10.3 and does not exist in
  **any** 3.x release — every 3.x version publishes `autoload.psr-4` and no `autoload.files`,
  so it cannot define a global function at all. Detection therefore returned `null` for every
  application on the current series, the resend countdown's inline script shipped with no
  nonce, and a strict policy blocked it **silently** — the countdown never ran and the button
  stayed live, so a reader who clicked too early met a rejection instead of a visible wait.

  It now reads the `csp-nonce` container binding that package actually registers — the same
  one its own `@cspNonce` directive reads — and keeps the function as a fallback for
  applications that define one themselves. Both are probed by name, so this package still
  references none of that package's symbols and stays installable without it.

  Reported independently by four consuming applications, which is what a failure with no error
  message costs.

- **The WireKit screens can be served under a strict policy at all.** The same nonce now
  reaches three more tags that a strict policy rejects just as hard: the WireKit layout's
  inline `<style>` block — which was this package's own, and had never carried one — and the
  `<link>` and `<script>` WireKit itself writes, both of which accept a nonce as of WireKit
  2.24.0. Under a policy built on `'strict-dynamic'` the nonce is the only thing that grants a
  tag, so before this the screen rendered unstyled with nothing in the logs.

- **The WireKit layout emitted its two script tags in the wrong order.** `@wirekitScripts`
  registers WireKit's Alpine plugins on the `alpine:init` event and `@livewireScripts` is what
  boots Alpine, so WireKit has to come first — WireKit's own installer writes exactly that order
  when it generates a layout. This layout had them reversed, which can cost the one-time-code
  field its auto-advance and its paste distribution while the field still accepts typing one box
  at a time. Nothing caught it because the browser suite asserts the screens render *styled*, and
  styling is CSS; a missed plugin registration is invisible to it. A rendering guard now pins the
  order.

- US spelling on the published surface. Eight British spellings had accumulated across four
  source files, a Blade view and this changelog.

### Changed

- **The one-time-code screen renders the boxed field for every alphabet.** WireKit's
  `otp-input` used to accept digits only and enforced it four ways, so the shipped default
  alphabet — `ABCDEFGHJKMNPQRSTUVWXYZ23456789`, mostly letters — could not be typed into it:
  every keystroke was discarded and the boxes stayed empty. This package worked around that by
  rendering a single monospace field whenever the alphabet contained letters. WireKit 2.24.0
  added an `alphabet` prop that derives the typing filter, the paste filter, the keyboard hint
  and the validation pattern from one value, so the workaround is gone and the boxed field is
  back for everyone. A single-case alphabet is now matched case-insensitively too, so a code
  typed in lowercase is accepted rather than silently refused.

  **If you published `resources/views/vendor/email-magic-link/wirekit/`, republish it** to pick
  this up. Nothing else changes: the plain Blade screens use a single field either way, and the
  flow, routes and validation are untouched.

- **A host that cannot grant `'unsafe-eval'` no longer has to give up the WireKit look.**
  Setting WireKit's own `wirekit.scripts.bundle` to `'csp'` serves a build made against Alpine's
  CSP distribution. The documentation used to say the only option was `ui.mode = 'blade'`; it
  now names both.

### Changed — development only

Nothing in this section changes what the package does at runtime. It is recorded because
`composer.json` and `CONTRIBUTING.md` are part of the published package, so a reader of the
public repository sees the difference.

- **The development toolchain moved to Pest 5**, together with its plugin set (browser,
  Laravel, type-coverage, plus the PHPStan extension, the Rector set, the agent helper and
  the evals plugin). The published requirement is unchanged and still `php: ^8.4` — on
  8.4.0 the runtime tree resolves to the Symfony 8.0 line and installs cleanly. **Working
  on the package now needs PHP 8.4.1 or newer**, because the test toolchain pulls Symfony
  8.1, which requires it. `CONTRIBUTING.md` says so, and names the confusing symptom: on
  exactly 8.4.0 `composer install` fails citing `symfony/process`, never Pest.
- `composer.json` gains a `test:evals` script and drops the finite `process-timeout` in
  favor of `0`. Both are development-side only; no runtime dependency, autoload entry or
  published default moved.

## [0.19.0] - 2026-07-26

### Added

- **`php artisan email-magic-link:doctor`** — compares your published config against the one the
  installed version ships and names every key your file does not mention. Publishing the config
  freezes it at that version; the package still merges its own defaults underneath, so everything
  keeps working, but a setting you cannot see is a setting you cannot tune. One consuming
  application was found running the resend guard on defaults its config file had never heard of.
  It reports keys the package no longer knows too, since a removed key and a typo look identical
  from the file. Exits `0` either way — a drifted config is a thing to read, not a thing to fail a
  deploy on.
- **Optional self-scheduling of the token purge.** Set `prune.schedule = true` and the package
  registers `email-magic-link:purge` in your scheduler (`prune.frequency`: hourly, daily, weekly,
  monthly), so retention no longer needs a line in your own file. Off by default: a package that
  deletes rows on a cadence nobody chose is making your decision, and an application that already
  wires the command itself would end up running it twice.
- **A CSP nonce for the resend countdown.** Its inline `<script>` now carries the application's
  nonce, so a strict Content-Security-Policy no longer blocks it — silently, which is what made
  this hard to notice: the countdown is progressive enhancement, so a blocked script produces no
  error, just a button that never counts down. The bundled default detects `csp_nonce()` with no
  configuration; point `ui.script_nonce` at your own `ScriptNonce` implementation when your nonce
  lives elsewhere.

### Fixed

- **`resend.enabled` was a global kill-switch.** It was checked inside the guard itself, so it
  disarmed *every* key — including the ones your own application guards with the same service,
  which the contract explicitly invites. An operator setting `EMAIL_MAGIC_LINK_RESEND=false` to
  stop magic-link throttling could silently remove flood protection from an unrelated subsystem,
  with no warning and no failing test. The switch now governs this package's request endpoint
  only. If you pinned `resend.enabled` to `true` to work around this, you no longer need to.
- **A published config could not inherit nested defaults it predates.** The merge was shallow, so
  a host that published once received new top-level keys from later releases but never a key added
  inside a block it already had — that key stayed `null` instead of its shipped default, silently.
  Measured on a real upgrade: `routes.intended` left the intended-redirect off, and `ui.styles`
  handed `null` to code expecting a list. Lists still replace wholesale rather than merging, so a
  guard you removed from `guards` cannot come back.
- **`pt-PT` was written in the formal `você` form.** It shipped as a byte-identical copy of the
  base bundle, so the pt-PT/pt-BR split carried none of the difference it exists for. European
  Portuguese now addresses the reader as `tu` throughout, matching every other locale's register;
  `pt-BR` keeps `você`.
- **The WireKit one-time-code screen could not accept the codes this package issues.** WireKit's
  `otp-input` is digits-only and enforces it four ways — typing a non-digit clears the box,
  pasting strips it, `inputmode` is numeric, `pattern` is `[0-9]`. The shipped default
  `code_alphabet` is `ABCDEFGHJKMNPQRSTUVWXYZ23456789`, mostly letters. So on a default install
  the screen erased every character the user typed from the code they had just been mailed, with
  no error to explain it. The boxed field is now used only when the configured alphabet really is
  numeric, where it is correct; otherwise the screen renders a monospace text field, which is what
  the plain Blade screen has always used.

  Nothing is lost by the swap: auto-advance, arrow navigation and paste-distribution are all
  digit-filtered, so none of them ever worked for a letter. This is not a new defect — it has been
  present since the WireKit screens shipped, and it survived because the browser suite renders that
  screen but never entered a code. It does now.
- **The delivery choice on the WireKit request screen had no group label.** With both channels
  enabled, a screen reader announced "Magic link" and "One-time code" with nothing saying what was
  being chosen. It is now a real `fieldset` with a `legend`, matching the plain Blade screen, which
  had it all along.
- **The resend countdown announced itself once a second.** It was a polite live region, and its text
  changes every second, so waiting thirty seconds meant hearing the remaining time read out thirty
  times with no way to interrupt. It is now a timer region: the value is read when the reader
  navigates to it, never on its own. It gains a translatable accessible name in its place —
  a new `resend_countdown_label` string in all eleven bundled locales, which reaches you even if you
  published the translations at an earlier version, because a package's own lines are the base a
  published override merges into.

### Changed

- `en-GB`, `en-US` and `pt-BR` now delegate to their base bundle with a one-line `require` instead
  of holding a duplicate copy, so there is nothing to keep in step by hand. They resolve exactly as
  before. (They are deliberately not removed: Laravel falls back to `app.fallback_locale`, not to
  the base language, so an application whose fallback is `de` would serve German on `en-GB`.)
- **The `ui` config block now states what the WireKit screens need from a
  Content-Security-Policy.** `ui.script_nonce` covers this package's own inline script, which is
  the whole story for the plain screens. The WireKit screens additionally need `'unsafe-eval'` in
  `script-src`, because WireKit's components are driven by Alpine and Alpine compiles its
  expressions with the `Function` constructor — on these screens that is the one-time-code field,
  whose digit boxes stop advancing without it. Like the blocked-script case, it fails silently.
  A host whose policy cannot grant `'unsafe-eval'` should set `ui.mode` to `blade`.

  Comment-only: no key was added, moved or renamed, so a published config keeps working and
  `email-magic-link:doctor` reports no drift.

## [0.18.0] - 2026-07-26

### Added

- A bundled **Laravel Boost skill** (`resources/boost/skills/email-magic-link-for-laravel/SKILL.md`).
  Boost surfaces it inside consuming applications, so an agent integrating the package works from
  the package's own adoption guidance — the routes, the config keys that shape an integration, the
  Mint API, and the anti-patterns that quietly remove what the package is for.
- An **umbrella publish tag**. `php artisan vendor:publish --tag="email-magic-link"` now publishes
  every group at once; previously `--tag` took one group name at a time and there was no way to
  publish everything, so a consumer had to know all four names and would miss any group added later.

### Changed

- The documentation moved out of the README to
  [docs.pushery.com/email-magic-link-for-laravel](https://docs.pushery.com/email-magic-link-for-laravel/).
  Everything the README carried — the detailed installation steps, every configuration key, the
  Mint API, multi-use and passphrase-gated links, the resend guard, the two-factor handoff, the
  JSON contract, the extension points and the security model — is there, restructured into
  navigable pages rather than shortened. The README is now a showcase that links to them, so a
  reader no longer scrolls a manual to find one default.

### Fixed

- The `EmailMagicLink` facade's `@method` annotation for `issueLink()` advertised only `$user` and
  `$guard`, so calling it with the `maxUses`, `passphrase` or `baseUrl` arguments added in `0.17.0`
  failed static analysis even though it worked at runtime. The annotation now matches the
  `MagicLinkIssuer` contract, and a test keeps the two in step.
- **Published migrations kept their `0001_01_01_*` ordering prefix.** That prefix is correct while
  the package auto-loads them, and wrong once they land in an application's `database/migrations`,
  where it sorts them before `create_users_table` — so `migrate` on a fresh application tried to
  create a table with a foreign key to a `users` table that did not exist yet. They are now
  published through `publishesMigrations()`, which rewrites the prefix to the publish date.
- **A non-string `limiters.request` / `limiters.consume` config value threw during route
  registration**, i.e. on every request, with an error pointing at the package's routes file rather
  than at the host's configuration. Both are now resolved through the package's own typed config
  accessor, which falls back to the documented default.

## [0.17.1] - 2026-07-12

### Added

- A README recipe for **authorizing a gated resource without login** — a one-time
  file download or gated view. Mint a single-use token with the Mint-API /
  `TokenStore` and consume it on your own route with `claimLink()`; a successful
  claim authorizes serving the resource without creating a session. No new
  channel, no serialized payload — it reuses the existing single-use,
  hashed-at-rest token model.

## [0.17.0] - 2026-07-11

### Added

- **Per-link base-URL override.** `issueLink($user, baseUrl: 'https://tenant-a.example.com')`
  builds the confirmation link for another host — useful for multi-domain or
  multi-tenant apps. The signature is computed over the final host, so the link
  verifies only when visited there and there is no open redirect.
- **Optional per-link passphrase gate.** A magic link can now require a shared
  secret — `issueLink($user, passphrase: '…')` — that the recipient enters on the
  confirmation page before the link is consumed. The passphrase is stored only as
  a bcrypt hash and verified before the token is spent, so a wrong passphrase
  never consumes a use of a multi-use link, and wrong or missing passphrases fail
  through the same generic, rate-limited response as any other bad link. This is
  a lightweight gate, **not** two-factor authentication: a passphrase-gated link
  for a two-factor user still hands off to the Fortify TOTP challenge afterwards —
  the passphrase never replaces or bypasses the second factor.
- **Bounded multi-use links.** A magic link can now be redeemed a configurable
  number of times before it is spent — pass `issueLink($user, maxUses: 3)`, or
  set the `max_uses` config default. Each redemption is decremented atomically in
  the same conditional `UPDATE` that consumes the token (never read-then-write),
  so concurrent redemptions can never exceed the limit; this is proven under real
  PostgreSQL and MySQL 8.4 row locking. An exhausted link behaves exactly like a
  spent or expired one, so it stays enumeration-resistant. The default is 1
  (single-use, unchanged), and one-time codes are always single-use.

  A custom `TokenStore` or `MagicLinkIssuer` implementation must match the widened
  signatures: `TokenStore::issue()` gains optional `?int $maxUses = null` and
  `?string $passphrase = null`, `claimLink()` gains `?string $passphrase = null`,
  `TokenStore` adds `requiresPassphrase(string $token): bool`, and
  `MagicLinkIssuer::issueLink()` gains optional `?int $maxUses`, `?string
  $passphrase` and `?string $baseUrl` parameters. Callers of these methods are
  unaffected. The token table gains `uses_remaining` and `passphrase_hash`
  columns — run `php artisan migrate` after upgrading.
- The response to an invalid or expired magic link or one-time code is now
  configurable under a new `invalid_response` config block. Choose `redirect`
  (the previous behavior, still the default), `view` to render your own error
  page, `abort` to return an HTTP status through your app's error page, or `json`
  to return the `{message, error}` envelope to every client — or point `via` at
  your own `EmailMagicLink\Contracts\InvalidLinkResponder` implementation for
  full control. Every strategy keeps the response generic and identical for an
  unknown versus an expired token, so the flow stays enumeration-resistant, and
  the JSON error code is configurable via `invalid_response.error_code`.

## [0.16.1] - 2026-07-11

### Fixed

- The PHP version badge in the README renders again. It relied on the
  `packagist/php-v` shields.io route, which currently returns empty for every
  package (a broken upstream endpoint, not specific to this package); it now reads
  the supported PHP version from the package's own requirement via the
  `packagist/dependency-v` route.

## [0.16.0] - 2026-07-07

### Added

- A **resend guard** that layers an escalating cooldown plus a rolling cap on top
  of the existing per-minute limiters, so a repeatedly clicked "send again" can no
  longer flood an inbox. After each send the next one for that email is held back a
  little longer (30s → 60s → 120s …, up to a ceiling) and no more than five go out
  per rolling hour. All values are configurable under the new `resend` config block,
  and the whole guard can be switched off with `resend.enabled = false`. It is keyed
  on the submitted email alone — never on whether an account exists — so it stays
  enumeration-safe, and it clears itself once a link or code for the address is
  verified, so a real sign-in is never punished.
- A held-back request now tells the caller how many seconds remain instead of a bare
  error: the bundled request screen disables its button and counts down, and JSON
  clients receive a `429` with a `Retry-After` header and a stable
  `"error": "resend_throttled"` code. The new `resend_throttled` message ships
  translated in every bundled locale.
- The guard is a **public, host-consumable service**: inject the
  `EmailMagicLink\Contracts\ResendGuard` contract and call `attempt()`, `peek()`, and
  `reset()` with a key of your own to protect your app's own mail-sending endpoints
  (a "resend code" button on a custom challenge, a re-invite, a reset resend). It
  needs a cache store that supports atomic locks and fails closed on one that does
  not.

## [0.15.2] - 2026-07-05

### Added

- The token-claim path is now tested against **MySQL 8.4** — the database engine
  Laravel Cloud runs (alongside PostgreSQL) — so the package is proven to work on
  Laravel Cloud out of the box. The atomic single-use link claim and the
  one-time-code lockout are now exercised under real InnoDB row locking, closing
  the gap that in-memory SQLite (whose row locking is a no-op) could not cover.

## [0.15.1] - 2026-07-04

### Changed

- Documentation and the `email-magic-link:install` command now spell out the two
  setup steps that are easy to miss: running `php artisan migrate` to create the
  token table, and keeping a queue worker running (or using the `sync` queue
  connection locally) because the magic-link email is dispatched to the queue.

## [0.15.0] - 2026-06-29

### Fixed

- The WireKit sign-in screens rendered unstyled. The layout never injected
  WireKit's `@wirekitStyles`, so none of its design tokens (`--color-wk-*`,
  `--padding-wk-*`, …) were defined and every component fell back to a
  transparent, padding-less default. The layout now injects `@wirekitStyles`,
  wraps each card in `<x-wirekit::card.body>` so its content is padded, spaces
  the fields with `<x-wirekit::stack>`, and lets a long one-time code wrap
  rather than forcing a horizontal scroll on narrow phones. The page shell is
  now self-contained, so the screens center correctly even when the host's
  Tailwind build does not scan the package's own views.

### Added

- `ui.styles`: a list of plain stylesheet URLs to `<link>` into the WireKit
  layout, for hosts that ship a pre-compiled stylesheet instead of (or alongside)
  a Vite build. `ui.vite` now also accepts `false` to skip `@vite` entirely on a
  non-Vite host.

## [0.14.0] - 2026-06-25

### Added

- Bundle the regional locale variants `en-GB`, `en-US`, `pt-PT`, and `pt-BR` (copies of the
  `en`/`pt` messages, ready for regional refinement), so apps that distinguish them get fully
  localized magic-link screens and emails with no fallback. `nl` and the existing locales are
  unchanged.
- A public Mint-API for issuing magic links and one-time codes **without sending
  mail**, so you can deliver them over any channel (SMS, chat, an existing email,
  a queued job). Use the `EmailMagicLink` facade or inject the new
  `MagicLinkIssuer` contract: `issueLink($user)` returns a signed single-use
  `IssuedLink` (URL plus expiry) and `issueCode($user)` returns an `IssuedCode`.
  Minted credentials are hashed at rest and single-use exactly like the emailed
  flow. Issuance re-resolves the user through the target guard's provider and
  fails closed (`UserNotInGuardException`, `UnknownGuardException`,
  `MagicLinkDisabledException`) rather than minting a dead or misdirected token.

## [0.13.3] - 2026-06-23

### Changed

- The Composer dist is now lean: a shipped `.gitattributes` marks the marketing
  banner (`art/`), repository metadata (`.github/`, `CHANGELOG.md`,
  `CONTRIBUTING.md`), and itself as `export-ignore`, so the installed package
  carries only the runtime code, config, views, translations, and license.

## [0.13.2] - 2026-06-23

### Added

- GitHub issue templates (bug report and feature request forms, plus a chooser
  config that routes security reports to private disclosure). Repository metadata
  only; the installed package and its API are unchanged.

## [0.13.1] - 2026-06-23

### Added

- A header banner and a short "Built by Pushery" section in the README. The
  banner ships in a new `art/` directory; the package API is unchanged.

## [0.13.0] - 2026-06-22

### Fixed

- The status, invalid-or-expired, and challenge-failed response messages were
  hardcoded in English and ignored the active locale. They now run through the
  translator like the rest of the package, with translations in all seven bundled
  locales (en/de/es/fr/it/nl/pt). A new guard test fails the build if any controller
  response reintroduces a hardcoded user-facing string instead of using the
  translator, so this gap cannot recur.

## [0.12.0] - 2026-06-22

### Added

- Per-channel token lifetimes. The new `link_ttl` and `code_ttl` config keys give
  links and codes their own expiry — for example a shorter, hand-typed code — while
  `ttl` remains the default both inherit when an override is unset or non-positive.
  The notification's "expires in N minutes" line and the link's signed-route expiry
  follow the channel's lifetime.

## [0.11.0] - 2026-06-22

### Added

- A `CaptchaGuard` extension point. Point the new `captcha` config at a class
  implementing `EmailMagicLink\Contracts\CaptchaGuard` to verify a CAPTCHA
  (hCaptcha, Turnstile, reCAPTCHA) or any pre-issue challenge before a link or code
  is issued. It runs before the user lookup, so a failed challenge rejects the
  request identically whether or not the account exists, and returns a
  `captcha_failed` error (JSON) or a form error. The default applies no challenge.

## [0.10.0] - 2026-06-22

### Added

- A stable JSON error envelope for the API variant: failed consumptions now return
  `{ "message": …, "error": "invalid_or_expired" }`, a machine-readable code a SPA
  or mobile client can branch on without parsing the human message.
- The two-factor hand-off now answers an API client with
  `{ "authenticated": false, "two_factor": true, "redirect": … }` instead of a bare
  redirect, so the client knows it must complete the challenge and where to go.

### Changed

- Documented the full JSON token-exchange contract (success, two-factor, error,
  validation, and rate-limit shapes) in the README.

## [0.9.0] - 2026-06-22

### Added

- `MagicLinkAuthenticated($user, $guard, $request)` event, fired the moment a user
  is actually logged in (never for a two-factor hand-off) — the precise signal for
  an audit log, carrying the guard.
- `MagicLinkConsumptionFailed($reason, $request)` event, fired on every failed
  consume. The `ClaimFailure` reason distinguishes a stale or unknown token from a
  wrong code or a brute-force `LockedOut`, so a host can log all failures and alert
  on lockouts without the user-facing response ever leaking the reason.

## [0.8.0] - 2026-06-22

### Added

- Multi-guard sign-in. A request may select a guard (from the new `guards`
  allowlist) via a `guard` field; the token is issued for that guard, the user is
  resolved through its provider, and login completes on it. Unknown guards fall
  back to the default. The link and code flows are both guard-aware.

### Changed

- The `MagicLinkAuthenticator::authenticate()` contract gains a `string $guard`
  argument (before `$remember`). Custom authenticators must add the parameter.

## [0.7.0] - 2026-06-22

### Added

- The post-login redirect now returns the user to the URL they originally requested
  (the protected route that triggered the flow), falling back to `redirect_to`. It
  applies to both the browser redirect and the API response, and can be turned off
  with the new `routes.intended` config.

### Changed

- The API response `redirect` field is now the resolved absolute destination URL
  (the intended URL when present, otherwise `redirect_to`).

## [0.6.0] - 2026-06-22

### Added

- Bundled Italian, Dutch, and Portuguese translations, bringing the built-in locales
  to English, German, Spanish, French, Italian, Dutch, and Portuguese.

## [0.5.0] - 2026-06-22

### Added

- Bundled German, Spanish, and French translations alongside the English baseline,
  so the sign-in screens and notification follow the application's locale out of the box.

## [0.4.0] - 2026-06-22

### Added

- Optional WireKit (`pushery/wirekit`) sign-in screens. When WireKit is installed
  the views render with its components automatically; otherwise the plain Blade
  views are used. Controlled by the new `ui.mode` (`auto` / `blade`) and `ui.vite`
  configuration. The routes, CSRF-protected POSTs, and single-use consumption are
  unchanged — only the presentation differs.

## [0.3.1] - 2026-06-22

### Added

- Packagist badges (version, downloads, PHP version, license) in the README.

### Documentation

- Document that throttled (429) responses carry the `Retry-After` and
  `X-RateLimit-*` headers, so API and SPA clients can back off correctly.

## [0.3.0] - 2026-06-22

### Added

- Translatable user-facing strings: the views and the mail notification now resolve
  every string through the `email-magic-link` translation namespace, with publishable
  language files (`--tag=email-magic-link-lang`).

## [0.2.0] - 2026-06-22

### Added

- An `email-magic-link:install` command that publishes the configuration (and,
  with `--views`, the Blade views) and prints the setup steps.

## [0.1.1] - 2026-06-22

### Security

- Normalize the one-time-code regex with the `/u` flag for multibyte safety.

### Documentation

- Recommend layering a CAPTCHA on the request form for high-risk deployments.

## [0.1.0] - 2026-06-22

### Added

- Passwordless email authentication via magic links and one-time codes.
- Scanner-safe, prefetch-safe consumption: an inert signed `GET` confirmation page
  and a `POST`-only, atomically claimed single-use token.
- Optional, isolated Laravel Fortify bridge that routes a confirmed-two-factor user
  through Fortify's challenge with no bypass, verified end-to-end against the real
  Fortify TOTP flow.
- Enumeration-resistant request endpoint, per-email and per-IP rate limiting, and a
  per-token attempt lockout for code mode.
- Boot-time, fail-closed entropy guardrail that refuses brute-forceable code
  configurations, with the generator and guardrail sharing one canonical
  distinct-character alphabet.
- An `email-magic-link:purge` command to delete expired and consumed tokens.
- Swappable authenticator, user-lookup, token-store, and notification, plus
  observability events (`MagicLinkRequested`, `MagicLinkVerified`,
  `TwoFactorChallengeRequired`).
- Publishable configuration, migration, and views.

[Unreleased]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.48.4...HEAD
[0.48.4]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.48.3...v0.48.4
[0.48.3]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.48.2...v0.48.3
[0.48.2]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.48.1...v0.48.2
[0.48.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.48.0...v0.48.1
[0.48.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.47.0...v0.48.0
[0.47.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.46.0...v0.47.0
[0.46.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.45.0...v0.46.0
[0.45.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.44.0...v0.45.0
[0.44.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.43.0...v0.44.0
[0.43.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.42.0...v0.43.0
[0.42.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.41.1...v0.42.0
[0.41.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.41.0...v0.41.1
[0.41.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.40.0...v0.41.0
[0.40.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.39.1...v0.40.0
[0.39.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.39.0...v0.39.1
[0.39.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.38.0...v0.39.0
[0.38.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.37.0...v0.38.0
[0.37.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.36.0...v0.37.0
[0.36.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.35.0...v0.36.0
[0.35.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.34.0...v0.35.0
[0.34.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.33.2...v0.34.0
[0.33.2]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.33.1...v0.33.2
[0.33.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.33.0...v0.33.1
[0.33.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.32.0...v0.33.0
[0.32.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.31.0...v0.32.0
[0.31.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.30.0...v0.31.0
[0.30.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.29.0...v0.30.0
[0.29.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.28.0...v0.29.0
[0.28.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.27.1...v0.28.0
[0.27.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.27.0...v0.27.1
[0.27.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.26.3...v0.27.0
[0.26.3]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.26.2...v0.26.3
[0.26.2]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.26.1...v0.26.2
[0.26.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.26.0...v0.26.1
[0.26.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.25.0...v0.26.0
[0.25.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.24.1...v0.25.0
[0.24.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.24.0...v0.24.1
[0.24.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.23.0...v0.24.0
[0.23.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.22.0...v0.23.0
[0.22.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.21.0...v0.22.0
[0.21.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.20.2...v0.21.0
[0.20.2]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.20.1...v0.20.2
[0.20.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.20.0...v0.20.1
[0.20.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.19.0...v0.20.0
[0.19.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.18.0...v0.19.0
[0.18.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.17.1...v0.18.0
[0.17.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.17.0...v0.17.1
[0.17.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.16.1...v0.17.0
[0.16.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.16.0...v0.16.1
[0.16.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.15.2...v0.16.0
[0.15.2]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.15.1...v0.15.2
[0.15.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.15.0...v0.15.1
[0.15.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.14.0...v0.15.0
[0.14.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.13.3...v0.14.0
[0.13.3]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.13.2...v0.13.3
[0.13.2]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.13.1...v0.13.2
[0.13.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.13.0...v0.13.1
[0.13.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.12.0...v0.13.0
[0.12.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.11.0...v0.12.0
[0.11.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.10.0...v0.11.0
[0.10.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.9.0...v0.10.0
[0.9.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.8.0...v0.9.0
[0.8.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.3.1...v0.4.0
[0.3.1]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/pushery/email-magic-link-for-laravel/compare/v0.1.1...v0.2.0
[0.1.1]: https://github.com/pushery/email-magic-link-for-laravel/releases/tag/v0.1.1
