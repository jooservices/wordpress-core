<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cache;

use JOOservices\Core\Cache\CacheFlushGuard;
use PHPUnit\Framework\TestCase;

/**
 * The switch with its answer decided at construction: what a test and a non-WordPress
 * host use, while the deployment's real answer comes from the adapter.
 */
final class CacheFlushGuardTest extends TestCase
{
    public function testItCarriesWhatTheDeploymentChose(): void
    {
        self::assertFalse((new CacheFlushGuard(false))->enabled());
        self::assertTrue((new CacheFlushGuard(true))->enabled());
    }

    public function testTheSwitchIsNamedSoARefusalCanQuoteIt(): void
    {
        self::assertSame('JOOS_CACHE_FLUSH', CacheFlushGuard::SWITCH);
    }
}
