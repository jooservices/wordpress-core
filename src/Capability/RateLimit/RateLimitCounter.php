<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\RateLimit;

/**
 * Counts the calls one caller makes to one capability, somewhere that outlives the
 * process.
 *
 * A counter in memory would be no limit at all: every worker would start again from
 * zero, and a caller spreading its requests across them would never reach any limit. So
 * the port exists to be implemented by a store the whole site shares.
 */
interface RateLimitCounter
{
    /**
     * Count this call and say whether it is within the limit.
     *
     * The call is counted whether or not it is allowed, because a caller that keeps
     * calling while refused is exactly the caller the limit is for.
     */
    public function hit(string $bucket, RateLimit $limit): RateLimitDecision;
}
