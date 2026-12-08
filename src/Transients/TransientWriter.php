<?php

declare(strict_types=1);

namespace JOOservices\Core\Transients;

/**
 * Writes and removes transients.
 *
 * It is a port of its own rather than a method on the reader, because a caller that
 * may only read should be given something that can only read. It knows nothing about
 * which keys may be written: that stays the allowlist's job.
 */
interface TransientWriter
{
    /**
     * Stores the value with the lifetime the caller asked for and answers what the
     * site said: true when it stored the value, false when it did not. The port does
     * not try to tell a refused write from a write of a value already there, because
     * set_transient offers no such signal and reading the _transient_* options to
     * find one is exactly what the port must not do.
     */
    public function write(string $key, mixed $value, int $expiration): bool;

    /**
     * Removes the transient and answers what the site said: true when one was
     * removed, false when there was none or the removal was refused. The two are not
     * told apart here for the same reason a write is not: delete_transient offers no
     * signal that separates them.
     */
    public function delete(string $key): bool;
}
