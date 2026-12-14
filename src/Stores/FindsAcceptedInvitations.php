<?php

declare(strict_types=1);

namespace EmailMagicLink\Stores;

use EmailMagicLink\Models\Invitation;
use SensitiveParameter;

/**
 * An invitation store that names the invitation a token accepted.
 *
 * Optional beside the InvitationStore contract. The acceptance screen asks a store that implements
 * it for the invitation behind a spent token, and sends the person it invited, signed in under its
 * guard, on to the page an accepted invitation leads to. A store without it answers every spent
 * token with the generic refusal, as before.
 */
interface FindsAcceptedInvitations
{
    /** The invitation the token accepted, or null where the token names no accepted invitation. */
    public function accepted(#[SensitiveParameter] string $token): ?Invitation;
}
