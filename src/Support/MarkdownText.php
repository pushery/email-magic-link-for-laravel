<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * A value somebody typed, set into a Markdown mail as text.
 *
 * A mail notification is Markdown: Laravel renders its view and parses the result with CommonMark. The escaping of
 * `{{ }}` is HTML escaping and leaves Markdown alone, so a name typed as `[Support](https://example.com)` arrives as a
 * link in a mail the application sent. `Markdown::withSecuredEncoding()` is a switch of the application, not of this
 * package, and it covers `[`, `<` and `>` only.
 *
 * Kept on one line and without whitespace at its ends, a value can carry Markdown only through ASCII punctuation, and
 * a numeric character reference stands for its character as text, never as syntax. So a line break becomes a space,
 * and every ASCII punctuation character becomes its reference. The mail shows the characters as they were typed, and
 * its text version decodes the references back.
 *
 * A mail program links an address it finds in the text by itself, so an address in a value is broken as well, by a
 * look-alike for each character that makes one: the colon of `http:`, `https:` and `ftp:`, which opens an address even
 * without slashes, the dot behind a `www` that starts a word, a doubled slash or backslash, and each dot that can stand
 * in front of the last label of a domain name. So the dots in `Ph.D. Ada` and in `v1.2` stay, and so does the one at the
 * end of a value. An e-mail address in the letters of any script stays as typed, because a mail program opens it as a
 * new mail rather than as a page, and an address somebody copies has to be the one that was typed. One in which `www.`
 * starts a word, such as `www.example.com@example.org`, is broken like the rest, because a mail program finds a web
 * address there. Every value is text, so a URL the application means to link belongs in the line or in the action of
 * the mail, never in a value.
 *
 * Both methods return an HtmlString, which `{{ }}` prints as it is. The result is safe as HTML by itself, because the
 * references cover `<`, `>`, `&` and both quotes.
 *
 * Internal: no file this package publishes calls it. A published file runs in the host's own namespace, and the
 * first one to call this class would make it public API.
 *
 * @internal
 */
final class MarkdownText
{
    /** The 32 characters CommonMark counts as ASCII punctuation, in the order of the code table. */
    private const string PUNCTUATION = '!"#$%&\'()*+,-./:;<=>?@[\\]^_`{|}~';

    /** An e-mail address as a mail program finds one in text, in the letters of any script. */
    private const string MAIL_ADDRESS = '/([\p{L}\p{M}\p{N}._%+-]+@[\p{L}\p{M}\p{N}-]+(?:\.[\p{L}\p{M}\p{N}-]+)+)/u';

    /** The start of a web address inside an e-mail address. A letter outside ASCII in front of it does not hide it. */
    private const string WEB_ADDRESS = '/(?<![A-Za-z0-9_@.-])www\./i';

    /**
     * The scheme of an address up to its colon. A mail program drops the blanks from what stands between brackets or
     * quotes before it reads it, so `<ht tp:example.com>` is one as well.
     */
    private const string SCHEME = '/(?<![a-z0-9])((?:h[ \t]*t|f)[ \t]*t[ \t]*p[ \t]*(?:s[ \t]*)?)&#58;/i';

    /** A `www` that starts a word, up to its dot, read with blanks between its letters for the same reason. */
    private const string WWW = '/(?<![a-z0-9]|&#45;|&#46;|&#64;|&#95;)(w[ \t]*w[ \t]*w[ \t]*)&#46;/i';

    /**
     * The letters a browser reads as two or three ASCII letters in a host. Some of them are the ending of a country by
     * themselves: U+FB01 is `fi`. An older browser reads U+00DF and U+1E9E that way as well, as `ss`.
     */
    private const string LIGATURE = '[\x{DF}\x{0132}\x{0133}\x{01C7}-\x{01CC}\x{01F1}-\x{01F3}\x{1E9E}\x{FB00}-\x{FB06}]';

    /**
     * A dot that can stand in front of the last label of a domain name. That label starts with a letter and goes on
     * with a letter or a mark. So a dot stays at the end and in front of a blank, a digit or a punctuation character,
     * and in front of a letter that the end, a blank or a punctuation character follows, but for one a browser reads as
     * two or three ASCII letters. Any other dot is a match, whatever stands behind it, because a browser drops some
     * characters from a host and reads others as letters. It reads no punctuation character that way, but it decodes
     * what stands behind a percent sign, so that sign does not count as punctuation here. The blanks are named by their
     * category, because `\s` holds U+180E as well, which a browser drops.
     */
    private const string LAST_DOT = '/&#46;(?!\z|(?!&#37;)[\t\p{Z}\p{P}\d]|(?!'.self::LIGATURE.')\p{L}(?:\z|(?!&#37;)[\t\p{Z}\p{P}]))/u';

    /**
     * A trusted line, such as a translation, with each placeholder set to its value as text.
     *
     * The line keeps its Markdown and is escaped the way `{{ }}` escapes a string. The placeholders are the
     * translator's: `:key` takes the value, `:Key` the value with its first letter in capitals, and `:KEY` the value
     * in capitals. The line is read once, so a value that holds a placeholder of its own is text like the rest of it.
     * A value that ends on a period, such as `Acme Inc.`, ends the sentence where the line puts its own period right
     * after the placeholder, so the line's period is left out there and the sentence ends on one.
     *
     * @param  array<string, string>  $values
     */
    public static function interpolate(string $line, array $values): HtmlString
    {
        $replacements = [];
        $line = htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        foreach ($values as $key => $value) {
            $value = self::onOneLine($value);

            if (str_ends_with($value, '.')) {
                $placeholders = [':'.Str::ucfirst($key), ':'.Str::upper($key), ':'.$key];
                $line = str_replace(array_map(static fn (string $placeholder): string => $placeholder.'.', $placeholders), $placeholders, $line);
            }

            $replacements[':'.Str::ucfirst($key)] = self::neutral(Str::ucfirst($value));
            $replacements[':'.Str::upper($key)] = self::neutral(Str::upper($value));
            $replacements[':'.$key] = self::neutral($value);
        }

        return new HtmlString(strtr($line, $replacements));
    }

    /**
     * A value on its own, such as a greeting, as text.
     */
    public static function text(string $value): HtmlString
    {
        return new HtmlString(self::neutral($value));
    }

    /** The value without the characters a mail cannot carry, on one line and without whitespace at its ends. */
    private static function onOneLine(string $value): string
    {
        // A sequence that is not UTF-8 becomes U+FFFD, as it does under `{{ }}`, because the Markdown parser refuses a
        // mail that holds one. Everything else comes back as it was.
        $value = htmlspecialchars_decode(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_QUOTES);

        // The characters XML has no place for go first, but for the two that break a line. libxml2, which reads the
        // finished HTML for its styles, can drop them, and an address with one inside would be whole again in the mail.
        // Every run of whitespace that holds a line break becomes one space, and the ends are trimmed, so the value
        // stays on the line it was put on and cannot indent itself into a code block.
        return trim(Str::of($value)
            ->replaceMatches('/[\x00-\x08\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '')
            ->replaceMatches('/(?:\h*\R)+\h*/u', ' ')
            ->toString());
    }

    private static function neutral(string $value): string
    {
        // An e-mail address keeps its characters: the references it gets show the same ones. An address holds no slash
        // and no backslash, so a doubled one is broken wherever it stands.
        $text = '';

        foreach (Str::of(self::onOneLine($value))->split(self::MAIL_ADDRESS, flags: PREG_SPLIT_DELIM_CAPTURE) as $index => $part) {
            // The captured parts, at the odd places, are the addresses.
            $text .= $index % 2 === 1 && ! Str::isMatch(self::WEB_ADDRESS, $part)
                ? self::references($part)
                : self::broken(self::references($part));
        }

        // What opens a web address is broken in the whole value, because it can stand in front of an e-mail address,
        // and the letters of a scheme can be the last ones of an address in another script. The look-alikes are
        // U+2236 (ratio) and U+2024 (one dot leader).
        return Str::of($text)
            ->replaceMatches(self::SCHEME, '$1&#8758;')
            ->replaceMatches(self::WWW, '$1&#8228;')
            ->toString();
    }

    /** Every ASCII punctuation character of the text as its numeric reference. */
    private static function references(string $text): string
    {
        $references = [];

        foreach (str_split(self::PUNCTUATION) as $character) {
            $references[$character] = '&#'.ord($character).';';
        }

        return strtr($text, $references);
    }

    /** The text with each network path broken, and each dot that can stand in front of the last label of a domain name. */
    private static function broken(string $text): string
    {
        // The look-alikes are U+2044 (fraction slash), U+2216 (set minus) and U+2024 (one dot leader).
        return Str::of($text)
            ->replace(['&#47;&#47;', '&#92;&#92;'], ['&#8260;&#8260;', '&#8726;&#8726;'])
            ->replaceMatches(self::LAST_DOT, '&#8228;')
            ->toString();
    }
}
