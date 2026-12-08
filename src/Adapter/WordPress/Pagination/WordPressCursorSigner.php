<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Pagination;

use JOOservices\Core\Capability\Pagination\CursorSigner;

/**
 * Signs a cursor with the site's own secret.
 *
 * wp_salt gives a value unique to the installation that is already treated as a secret,
 * so Core stores no key of its own and a cursor issued by one site is refused by
 * another. The comparison is constant time, because a cursor is checked on every page of
 * every walk.
 */
final readonly class WordPressCursorSigner implements CursorSigner
{
    public function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, \wp_salt('auth'), true);
    }

    public function verify(string $payload, string $signature): bool
    {
        return hash_equals($this->sign($payload), $signature);
    }
}
