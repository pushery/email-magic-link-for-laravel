<?php

declare(strict_types=1);

namespace EmailMagicLink\Http\Requests;

use EmailMagicLink\Support\NormalizedEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Override;

/**
 * Validates a request to issue a magic link or code.
 *
 * Authorization is intentionally open: this is a pre-authentication endpoint
 * reachable by guests, so there is no actor or model to gate with a policy.
 */
final class SendMagicLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The length comes before the format, and `bail` stops there: the address
            // library never reads an address too long for the column.
            'email' => ['bail', 'required', 'string', 'max:255', 'email'],
            'channel' => ['sometimes', 'nullable', 'string', Rule::in(['link', 'code'])],
            // Not validated against the allowlist here: an unknown guard falls back
            // to the default in the controller, which keeps guards un-enumerable.
            'guard' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    #[Override]
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => NormalizedEmail::from($email)]);
        }
    }

    public function email(): string
    {
        $email = $this->validated('email');

        return is_string($email) ? $email : '';
    }

    public function requestedChannel(): ?string
    {
        $channel = $this->validated('channel');

        return is_string($channel) && $channel !== '' ? $channel : null;
    }

    public function requestedGuard(): ?string
    {
        $guard = $this->validated('guard');

        return is_string($guard) && $guard !== '' ? $guard : null;
    }
}
