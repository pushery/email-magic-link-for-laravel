@extends('email-magic-link::layout')

@section('title', __('email-magic-link::messages.code_title'))

@section('content')
    <h1>{{ __('email-magic-link::messages.code_heading') }}</h1>
    <p>{{ __('email-magic-link::messages.code_intro') }}</p>

    {{-- A title, the status, and the optional hint below it, as on the WireKit screens. --}}
    @if (session('status'))
        @php($emlSentHint = __('email-magic-link::messages.status_sent_hint'))
        <div class="status" role="status">
            <strong class="eml-status-title">{{ __('email-magic-link::messages.status_sent_title') }}</strong>
            {{ session('status') }}
            @if ($emlSentHint !== '')
                <span class="eml-status-hint">{{ $emlSentHint }}</span>
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('email-magic-link.code.consume') }}" data-email-magic-link-form="code">
        @csrf
        @if ($guard ?: \EmailMagicLink\Support\SentText::old('guard'))
            <input type="hidden" name="guard" value="{{ $guard ?: \EmailMagicLink\Support\SentText::old('guard') }}">
        @endif

        <label for="email">{{ __('email-magic-link::messages.email_label') }}</label>
        <input id="email" name="email" type="text" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="email" required value="{{ $email ?: \EmailMagicLink\Support\SentText::old('email') }}"
            @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>

        <label for="code" class="eml-code-label">{{ __('email-magic-link::messages.code_label') }}</label>
        {{-- Capitals from the keyboard only where the server folds to them. A mixed alphabet is
             compared as typed, so a capital the keyboard chose is a wrong character, and a
             lower-case one is folded downward: both keep the case the person types. --}}
        @php($emlConfig = app(\EmailMagicLink\Support\MagicLinkConfig::class))
        @php($emlNumeric = $emlConfig->codeAlphabetIsNumeric())
        <input id="code" name="code" type="text" inputmode="{{ $emlNumeric ? 'numeric' : 'text' }}"
            @unless ($emlNumeric) autocapitalize="{{ $emlConfig->codeAlphabetCaseFolding() === 'upper' ? 'characters' : 'off' }}" spellcheck="false" @endunless
            autocomplete="one-time-code" required autofocus
            @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>

        {{-- Polite live regions, as WireKit makes the error line of a field. --}}
        @error('code')
            <p class="error" id="code-error" aria-live="polite" aria-atomic="true">{{ $message }}</p>
        @enderror

        @error('email')
            <p class="error" id="email-error" aria-live="polite" aria-atomic="true">{{ $message }}</p>
        @enderror

        @if (\EmailMagicLink\Support\MagicLinkRejection::flashed())
            <p class="eml-rejected"><a href="{{ route('email-magic-link.request.form') }}">{{ __('email-magic-link::messages.request_new_code') }}</a></p>
        @endif

        {{-- Kept across a refused code: the refusal flashes the choice back with the email. --}}
        @if ($offerRemember ?? false)
            <label class="eml-remember"><input type="checkbox" name="remember" value="1" @checked(old('remember') === '1')> {{ __('email-magic-link::messages.remember_label') }}</label>
        @endif

        <button type="submit">{{ __('email-magic-link::messages.sign_in') }}</button>

        @if (($emlSignInUrl = app(\EmailMagicLink\Support\MagicLinkConfig::class)->uiSignInUrl()) !== null)
            <p class="eml-sign-in"><a href="{{ $emlSignInUrl }}">{{ __('email-magic-link::messages.back_to_sign_in') }}</a></p>
        @endif
    </form>
@endsection
