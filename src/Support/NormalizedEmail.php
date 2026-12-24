<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

use Illuminate\Support\Str;

/**
 * The spellings of an address, and the one value every limiter key, cache key and lock takes for all of them.
 *
 * Str::trim() rather than trim(): it also strips the invisible characters a paste
 * carries (NBSP, zero-width space, BOM), which PHP's trim() leaves in place. Under
 * the framework's default middleware stack the input already arrived trimmed that
 * way, so the two spellings only diverged for a host that removed TrimStrings --
 * and then without an error, into a key that matched nothing.
 *
 * A domain outside ASCII has two spellings that name one inbox: its own letters, as in
 * `anna@bücher.de`, and the ASCII form every mail is sent to, as in
 * `anna@xn--bcher-kva.de`. Which of the two arrives is up to the browser. Chrome and Edge
 * turn the first into the second in a field of the type `email`, and an account holds
 * whichever arrived when it was created. So a key takes mailbox(), and a lookup asks for
 * each of spellings().
 */
final class NormalizedEmail
{
    /** The most characters a host name has, in either form (RFC 1035). */
    private const int LONGEST_HOST_NAME = 253;

    public static function from(string $email): string
    {
        return Str::lower(Str::trim($email));
    }

    /**
     * The address with its domain in ASCII: one value for every spelling of an inbox, and
     * another one for any other inbox. A domain without an ASCII form stays as it is, and so
     * does one longer than a host name: a limiter asks for this value before it counts, and to
     * encode a long text costs far more than the request it would refuse.
     */
    public static function mailbox(string $email): string
    {
        [$local, $domain] = self::parts(self::from($email));

        if (preg_match('/[^\x00-\x7F]/', $domain) !== 1 || mb_strlen($domain) > self::LONGEST_HOST_NAME) {
            return $local.$domain;
        }

        // The rules Symfony's mailer encodes a domain by, so the value is the address a mail goes to.
        $ascii = idn_to_ascii($domain, IDNA_USE_STD3_RULES | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ | IDNA_NONTRANSITIONAL_TO_ASCII);

        return $local.(is_string($ascii) ? $ascii : $domain);
    }

    /**
     * Every spelling an account can hold the address in, the given one first. An address whose
     * domain is written in one way gives one, so how often a lookup asks depends on the address
     * alone and never on an account.
     *
     * @return non-empty-list<string>
     */
    public static function spellings(string $email): array
    {
        $given = self::from($email);
        $ascii = self::mailbox($given);
        [$local, $domain] = self::parts($ascii);
        $letters = preg_match('/(?:^|\.)xn--/', $domain) === 1 ? idn_to_utf8($domain, IDNA_NONTRANSITIONAL_TO_UNICODE) : false;

        return array_values(array_unique([$given, $ascii, is_string($letters) ? $local.$letters : $ascii]));
    }

    /**
     * An address up to its at sign, and its domain. A text without one has no domain.
     *
     * @return array{string, string}
     */
    private static function parts(string $email): array
    {
        $domain = strrpos($email, '@');

        return $domain === false ? [$email, ''] : [substr($email, 0, $domain + 1), substr($email, $domain + 1)];
    }
}
