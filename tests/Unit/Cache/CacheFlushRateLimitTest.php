<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cache;

use JOOservices\Core\Cache\CacheCapabilities;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\RateLimit\RateLimit;
use PHPUnit\Framework\TestCase;

/**
 * The one capability of this set that declares a limit, and why it is that one.
 *
 * Flushing empties a cache the whole site then rebuilds, so a caller repeating it is the
 * outage the limit exists to prevent. The reads and the writes beside it cost a request
 * each and are left unlimited, because a limit on them would be a product decision about
 * every integration rather than a guard on one expensive operation.
 */
final class CacheFlushRateLimitTest extends TestCase
{
    public function testAC1TheFlushDeclaresHowOftenOneCallerMayRunIt(): void
    {
        $limit = self::contract('cache.flush@v1')->rateLimit;

        self::assertInstanceOf(RateLimit::class, $limit);
        self::assertSame(CacheCapabilities::FLUSHES_A_WINDOW, $limit->calls);
        self::assertSame(CacheCapabilities::FLUSH_WINDOW_SECONDS, $limit->windowSeconds);
    }

    public function testTheOtherCacheOperationsDeclareNone(): void
    {
        foreach (['cache.get@v1', 'cache.set@v1', 'cache.delete@v1'] as $key) {
            self::assertNull(self::contract($key)->rateLimit, $key);
        }
    }

    private static function contract(string $key): CapabilityContract
    {
        foreach (CacheCapabilities::contracts() as $contract) {
            if ($contract->key->toString() === $key) {
                return $contract;
            }
        }

        self::fail('No contract for ' . $key . '.');
    }
}
