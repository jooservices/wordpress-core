<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\RateLimit;

use InvalidArgumentException;
use JOOservices\Core\Capability\RateLimit\RateLimit;
use PHPUnit\Framework\TestCase;

/**
 * A limit is a number of calls in a window, and a limit that says neither is no limit.
 */
final class RateLimitTest extends TestCase
{
    public function testALimitCarriesItsCallsAndItsWindow(): void
    {
        $limit = new RateLimit(10, 60);

        self::assertSame(10, $limit->calls);
        self::assertSame(60, $limit->windowSeconds);
    }

    public function testALimitOfNoCallsIsRefused(): void
    {
        // A limit of zero would refuse every call, which is not a limit but a closed
        // capability: a capability nobody may run says so by not being registered.
        $this->expectException(InvalidArgumentException::class);

        new RateLimit(0, 60);
    }

    public function testAWindowOfNoTimeIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new RateLimit(10, 0);
    }
}
