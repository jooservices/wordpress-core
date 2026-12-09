<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\RateLimit;

use InvalidArgumentException;

/**
 * How often one caller may run a capability.
 *
 * The declaration sits on the contract, so the pipeline, the generated description and
 * every transport read the limit from one place and no handler counts its own calls. A
 * capability that declares none is not limited by Core at all.
 */
final readonly class RateLimit
{
    public function __construct(
        public int $calls,
        public int $windowSeconds,
    ) {
        if ($calls < 1 || $windowSeconds < 1) {
            throw new InvalidArgumentException(
                'A rate limit is at least one call in a window of at least one second.',
            );
        }
    }
}
