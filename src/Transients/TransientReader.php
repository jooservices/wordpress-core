<?php

declare(strict_types=1);

namespace JOOservices\Core\Transients;

/**
 * Reads one stored transient.
 *
 * The port answers what get_transient answers for the key and knows nothing about
 * which keys a caller may ask for: that is the allowlist's job, and keeping the two
 * apart is what lets a reader be swapped without changing what is exposed. A key
 * with no value, and one whose lifetime has passed, both answer false here; that is
 * an absence, not an error.
 */
interface TransientReader
{
    public function read(string $key): mixed;
}
