<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\RateLimit;

use JOOservices\Core\Adapter\WordPress\RateLimit\TransientRateLimitCounter;
use JOOservices\Core\Capability\RateLimit\RateLimit;
use PHPUnit\Framework\TestCase;

/**
 * The counter every worker of a site shares.
 *
 * The store stands in for the transients, and what matters is what the counter writes
 * into it: the count of the window, the moment the window ends, and a lifetime that ends
 * with it.
 */
final class TransientRateLimitCounterTest extends TestCase
{
    public function testAC4TheFirstCallStartsAWindowAndIsCountedInTheStore(): void
    {
        $store = new ArrayTransients();

        $decision = (new TransientRateLimitCounter($store, $store))->hit('user:7|cache.flush@v1', new RateLimit(2, 60));

        self::assertTrue($decision->allowed);
        self::assertSame(60, $decision->retryAfterSeconds);

        $written = $store->written[0] ?? null;

        self::assertIsArray($written);
        self::assertStringStartsWith(TransientRateLimitCounter::PREFIX, (string) $written['key']);
        self::assertSame(1, $written['value']['calls'] ?? null);
        self::assertSame(60, $written['expiration']);
    }

    public function testAC4TheNextCallCountsOnTopOfWhatTheStoreHolds(): void
    {
        // The second call is another process: all it has is what the first one wrote.
        $store = new ArrayTransients();
        $counter = new TransientRateLimitCounter($store, $store);
        $limit = new RateLimit(2, 60);

        $counter->hit('bucket', $limit);
        $second = $counter->hit('bucket', $limit);
        $third = $counter->hit('bucket', $limit);

        self::assertTrue($second->allowed);
        self::assertFalse($third->allowed, 'The third call of a limit of two is over it.');
    }

    public function testTheCallOverTheLimitIsStillCounted(): void
    {
        // A caller that keeps calling while refused is the caller the limit is for, so
        // its calls keep landing in the window rather than being forgotten.
        $store = new ArrayTransients();
        $counter = new TransientRateLimitCounter($store, $store);
        $limit = new RateLimit(1, 60);

        $counter->hit('bucket', $limit);
        $counter->hit('bucket', $limit);
        $counter->hit('bucket', $limit);

        self::assertSame(3, $store->values['calls'] ?? null);
    }

    public function testAWindowThatHasEndedStartsANewOne(): void
    {
        $store = new ArrayTransients();
        $store->stored = ['calls' => 9, 'ends' => time() - 1];

        $decision = (new TransientRateLimitCounter($store, $store))->hit('bucket', new RateLimit(2, 60));

        self::assertTrue($decision->allowed);
        self::assertSame(1, $store->values['calls'] ?? null);
    }

    public function testTheLifetimeEndsWithTheWindowRatherThanWithTheCall(): void
    {
        // A lifetime of a whole window on every call would never let the window end.
        $store = new ArrayTransients();
        $store->stored = ['calls' => 1, 'ends' => time() + 10];

        $decision = (new TransientRateLimitCounter($store, $store))->hit('bucket', new RateLimit(5, 60));

        self::assertSame(10, $decision->retryAfterSeconds);
        self::assertSame(10, $store->written[0]['expiration'] ?? null);
    }

    public function testSomethingElseUnderTheKeyStartsAWindowRatherThanCountingIt(): void
    {
        foreach ([false, 'not a window', ['calls' => 'many', 'ends' => time() + 10], ['calls' => -1]] as $stored) {
            $store = new ArrayTransients();
            $store->stored = $stored;

            $decision = (new TransientRateLimitCounter($store, $store))->hit('bucket', new RateLimit(2, 60));

            self::assertTrue($decision->allowed);
            self::assertSame(1, $store->values['calls'] ?? null);
        }
    }

    public function testACallWhoseCountTheStoreDidNotKeepIsRefused(): void
    {
        // While writes are refused the count never advances, so admitting the call would
        // leave the capability unlimited for as long as the store is failing.
        $store = new ArrayTransients();
        $store->keepsWrites = false;

        $decision = (new TransientRateLimitCounter($store, $store))->hit('bucket', new RateLimit(30, 60));

        self::assertFalse($decision->allowed, 'A reservation that was not stored must not admit the call.');
        self::assertSame(60, $decision->retryAfterSeconds);
    }

    public function testTwoCallersAreTwoCounters(): void
    {
        $store = new ArrayTransients();
        $counter = new TransientRateLimitCounter($store, $store);
        $limit = new RateLimit(1, 60);

        $counter->hit('user:7|cache.flush@v1', $limit);
        $other = $counter->hit('user:9|cache.flush@v1', $limit);

        self::assertTrue($other->allowed, "One caller's loop must not refuse another.");
    }
}
