<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Transients;

use JOOservices\Core\Transients\TransientWriter;

/**
 * Changes a transient through set_transient and delete_transient for the site that is
 * current now.
 *
 * Both functions answer false for a change the site did not perform and for one there
 * was nothing to perform, and neither offers a way to tell the two apart, so the port
 * passes that boolean through rather than guessing. Reading the _transient_* options
 * to disambiguate would be wrong twice: it is a write path around WordPress's own
 * functions, and with an external object cache the option is not where the value is.
 */
final readonly class WordPressTransientWriter implements TransientWriter
{
    public function write(string $key, mixed $value, int $expiration): bool
    {
        return \set_transient($key, $value, $expiration);
    }

    public function delete(string $key): bool
    {
        return \delete_transient($key);
    }
}
