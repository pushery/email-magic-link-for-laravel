{{-- The language the page speaks, not the one that was asked for: on a locale this package
     has no bundle for (and the host published none), the strings fall back, and a `lang`
     that still names the requested locale sends a screen reader to the wrong voice. --}}
@php($emlLocale = app('translator')->has('email-magic-link::messages.sign_in', app()->getLocale(), false) ? app()->getLocale() : (string) config('app.fallback_locale', 'en'))
@php($emlConfig = app(\EmailMagicLink\Support\MagicLinkConfig::class))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $emlLocale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    {{-- Before any stylesheet: where this URL carries the token, neither a CDN nor the next page of the
         application may read it, whatever policy a middleware of the application puts on the response. --}}
    @if (request()->route()?->hasParameter('token'))
        <meta name="referrer" content="no-referrer">
    @endif
    <title>@yield('title', __('email-magic-link::messages.sign_in')) &raquo; {{ $emlConfig->applicationName() }}</title>

    {{-- The application's per-response CSP nonce, or null when it has no policy.
         Under a strict policy a block without it is blocked, and the block below is the
         entire styling of these screens: the sign-in page would arrive unstyled. The
         countdown script degrades politely when it is blocked. This does not.

         Same seam the countdown partial uses. --}}
    @php($emlNonce = app(\EmailMagicLink\Contracts\ScriptNonce::class)->value())

    {{-- An expression rather than @if: a Blade conditional inside a tag leaves its
         whitespace behind, so the tag renders as `<style >`.

         Inline, not a file, and that was decided rather than inherited.
         The countdown's script moved out of the page so a strict `script-src 'self'`
         accepts it without a nonce, and the same argument appears to apply here. It does
         not: this whole screen fits inside one initial congestion window, so it paints in
         one round trip. A stylesheet in a file would cost a second one, render-blocking,
         on a page that is entirely above the fold — to save bytes the browser has already
         received. That is the standard treatment of critical CSS, and a test holds every
         bundled screen inside one round trip, the threshold the decision rests on. --}}
    <style{!! $emlNonce === null ? '' : ' nonce="'.e($emlNonce).'"' !!}>
        :root { color-scheme: light dark; }
        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100dvh; /* iOS Safari: the visible viewport, not the toolbar-inclusive one */
            display: grid;
            place-items: center;
            /* The header and footer slots make three rows, and a grid at least a viewport tall
               stretches its rows (align-content: normal) and centers each item inside its own:
               the wordmark ~230px above the card. Centering the rows keeps the three together. */
            align-content: center;
            font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
            background: Canvas;
            color: CanvasText;
        }
        main {
            width: 100%;
            max-width: 24rem;
            padding: 2rem;
            box-sizing: border-box;
        }
        h1 { font-size: 1.25rem; margin: 0 0 1rem; }
        p { line-height: 1.5; margin: 0 0 1rem; }
        label { display: block; font-weight: 600; margin: 0 0 0.25rem; }
        input[type="email"], input[type="text"], input[type="password"] {
            width: 100%;
            padding: 0.6rem 0.75rem;
            font-size: 1rem;
            box-sizing: border-box;
            border: 1px solid GrayText;
            border-radius: 0.5rem;
            background: Field;
            color: FieldText;
        }
        button, a.button {
            width: 100%;
            margin-top: 1rem;
            padding: 0.65rem 1rem;
            font-size: 1rem;
            font-weight: 600;
            border: 0;
            border-radius: 0.5rem;
            /* CanvasText on Canvas, not AccentColor: Chromium's default accent (#0075ff) puts
               white text at 4.2:1, below the 4.5:1 AA floor, in both color schemes. */
            background: CanvasText;
            color: Canvas;
            cursor: pointer;
        }
        .status { padding: 0.75rem 1rem; border-radius: 0.5rem; background: color-mix(in srgb, AccentColor 15%, transparent); margin-bottom: 1rem; }
        .error { color: #b00020; margin: 0.4rem 0 0; font-size: 0.9rem; }
        /* #b00020 is 2.55:1 on Chromium's dark Canvas (#121212); this pair is 8.1:1. */
        @media (prefers-color-scheme: dark) { .error { color: #ff8a80; } }
        button[aria-disabled="true"] { opacity: 0.6; cursor: default; }
        fieldset { border: 0; padding: 0; margin: 0 0 1rem; }
        fieldset label { display: flex; align-items: center; gap: 0.5rem; margin: 0; }
        /* The checkbox sits inside its label, so the whole row is the target. */
        .eml-remember { display: flex; align-items: center; gap: 0.5rem; margin: 1rem 0 0; }
        a.button { display: inline-block; width: auto; text-decoration: none; box-sizing: border-box; }
        /* A class, not a style attribute: `style-src-attr` is never satisfied by a nonce. */
        .eml-code-label { margin-top: 1rem; }
        .eml-rejected { margin: 0.6rem 0 0; font-size: 0.9rem; }
        .eml-sign-in { margin: 0.75rem 0 0; font-size: 0.9rem; }
        .eml-status-title { display: block; font-weight: 600; margin-bottom: 0.25rem; }
        .eml-status-hint { display: block; margin-top: 0.25rem; font-size: 0.9rem; }
        /* Touch floors: 44 px targets and rows where a thumb lands, as the WireKit path has. */
        @media (pointer: coarse) {
            input:not([type="radio"]):not([type="checkbox"]), button, a.button { min-height: 2.75rem; }
            fieldset label, .eml-remember { min-height: 2.75rem; }
        }
    </style>
</head>
<body>
    {{-- The consumer's two slots, above and below the card. Both are null by default and
         render nothing; `ui.header_view` is where a wordmark belongs and `ui.footer_view`
         where a language switcher does. They sit outside <main> on purpose: a brand mark and
         a locale control are not the main content of a sign-in screen. The body's grid stacks
         all three as centered rows, kept together by `align-content`, without either slot
         touching the card's width. --}}
    @if ($emlHeaderView = $emlConfig->uiHeaderView())
        @include($emlHeaderView)
    @endif
    <main>
        @yield('content')
    </main>
    @if ($emlFooterView = $emlConfig->uiFooterView())
        @include($emlFooterView)
    @endif
</body>
</html>
