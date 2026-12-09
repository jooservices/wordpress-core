<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\RateLimit;

use JOOservices\Core\Capability\RateLimit\RateLimit;
use JOOservices\Core\Capability\RateLimit\RateLimitCounter;
use JOOservices\Core\Capability\RateLimit\RateLimitDecision;

/**
 * Counts in memory, so a test can say which bucket the stage asked about and how the
 * stage behaves on the call that goes over.
 */
final class CountingRateLimitCounter implements RateLimitCounter
{
    /** @var array<string, int> */
    public array $calls = [];

    /** @var list<string> the buckets it was asked about, newest last */
    public array $buckets = [];

    public function __construct(private readonly int $retryAfter = 42)
    {
    }

    public function hit(string $bucket, RateLimit $limit): RateLimitDecision
    {
        $this->buckets[] = $bucket;
        $this->calls[$bucket] = ($this->calls[$bucket] ?? 0) + 1;

        return new RateLimitDecision($this->calls[$bucket] <= $limit->calls, $this->retryAfter);
    }
}
