<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pagination;

/**
 * Signs and checks a cursor with a secret only the site holds.
 *
 * Signing is what lets a cursor be opaque and still be trusted when it comes back: the
 * site does not have to remember the cursors it issued, and a cursor nobody signed is
 * refused. It is a port because where the secret lives is the site's business.
 */
interface CursorSigner
{
    public function sign(string $payload): string;

    public function verify(string $payload, string $signature): bool;
}
