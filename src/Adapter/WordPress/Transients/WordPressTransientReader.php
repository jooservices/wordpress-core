<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Transients;

use JOOservices\Core\Transients\TransientReader;

/**
 * Reads a transient through get_transient for the site that is current now.
 *
 * get_transient answers false both for a transient that is absent and for one a
 * caller stored as false, and offers no way to tell the two apart, so the port
 * reports exactly that false rather than guessing. Finding out would mean reading
 * the _transient_* options directly, and with an external object cache the option is
 * not where the value is. An expired transient therefore reads as absent: get_transient
 * returns false for it, the same answer a never-set transient gives, and that is a
 * value here rather than an error.
 */
final readonly class WordPressTransientReader implements TransientReader
{
    public function read(string $key): mixed
    {
        return \get_transient($key);
    }
}
