<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\RateLimit;

/**
 * What the counter says about the call being made: whether it is within the limit, and
 * when the window it belongs to ends.
 *
 * The caller is told when it may retry because a refusal with no hint leaves a client
 * guessing, and a client that guesses either waits too long or keeps hammering.
 */
final readonly class RateLimitDecision
{
    public function __construct(
        public bool $allowed,
        public int $retryAfterSeconds,
    ) {
    }
}
