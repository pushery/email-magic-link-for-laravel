<?php

declare(strict_types=1);

namespace EmailMagicLink\Support;

use EmailMagicLink\Contracts\TenantScope;

/**
 * The default: every request belongs to one scope, so the counts and the locks are keyed by the address or the
 * account alone.
 */
final class NoTenantScope implements TenantScope
{
    public function current(): string
    {
        return '';
    }
}
