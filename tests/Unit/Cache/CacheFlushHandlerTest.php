<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cache;

use JOOservices\Core\Cache\CacheFlushGuard;
use JOOservices\Core\Cache\CacheFlushHandler;
use JOOservices\Core\Cache\ExposedCacheGroups;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\TestCase;

/**
 * cache.flush@v1: the first operation Core ships refusing by default, able to say what
 * it would do before doing it, and bounded to the group it was asked about.
 */
final class CacheFlushHandlerTest extends TestCase
{
    public function testAC1FlushingIsRefusedWhileTheSwitchIsOffAndNothingIsTouched(): void
    {
        $cache = $this->cacheHolding();
        $handler = $this->handler($cache, false);

        try {
            $handler->handle(['group' => 'joos_module_state', 'dry_run' => false]);
            self::fail('A flush must be refused while the switch is off.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.cache.flush_disabled', $refusal->problemCode());
            self::assertSame(403, $refusal->status());
            // The refusal names the switch, so an operator knows which knob to turn.
            self::assertStringContainsString(CacheFlushGuard::SWITCH, $refusal->getMessage());
        }

        self::assertSame([], $cache->invalidated);
        self::assertSame('kept', $cache->get('joos_module_state', 'a'));
    }

    public function testAC2ADryRunReportsWhatItWouldFlushAndFlushesNothing(): void
    {
        $cache = $this->cacheHolding();
        $handler = $this->handler($cache, true);

        $answer = $handler->handle(['group' => 'joos_module_state', 'dry_run' => true]);

        self::assertSame(
            ['dry_run' => true, 'groups' => [['group' => 'joos_module_state', 'count' => null]]],
            $answer,
        );
        self::assertSame([], $cache->invalidated, 'A dry run must not reach the port.');
        self::assertSame('kept', $cache->get('joos_module_state', 'a'));
    }

    public function testAC3ARealFlushEmptiesTheGroupAndReportsIt(): void
    {
        $cache = $this->cacheHolding();
        $handler = $this->handler($cache, true);

        $answer = $handler->handle(['group' => 'joos_module_state', 'dry_run' => false]);

        self::assertSame(
            ['dry_run' => false, 'groups' => [['group' => 'joos_module_state', 'count' => null]]],
            $answer,
        );
        self::assertSame(['joos_module_state'], $cache->invalidated);
        self::assertNull($cache->get('joos_module_state', 'a'));
    }

    public function testAC4FlushingOneGroupLeavesTheOthersIntact(): void
    {
        $cache = $this->cacheHolding();
        $handler = $this->handler($cache, true);

        $handler->handle(['group' => 'joos_module_state', 'dry_run' => false]);

        self::assertNull($cache->get('joos_module_state', 'a'));
        self::assertSame('kept', $cache->get('joos_idempotency', 'b'));
    }

    public function testEveryExposedGroupIsFlushedWhenTheCallerAsksForAllOfThem(): void
    {
        $cache = $this->cacheHolding();
        $handler = $this->handler($cache, true);

        $answer = $handler->handle(['all' => true, 'dry_run' => false]);

        self::assertSame(
            [
                'dry_run' => false,
                'groups' => [
                    ['group' => 'joos_module_state', 'count' => null],
                    ['group' => 'joos_idempotency', 'count' => null],
                ],
            ],
            $answer,
        );
        self::assertSame(['joos_module_state', 'joos_idempotency'], $cache->invalidated);
    }

    public function testAGroupOutsideTheAllowlistIsRefusedBeforeAnythingIsFlushed(): void
    {
        $cache = $this->cacheHolding();
        $handler = $this->handler($cache, true);

        try {
            $handler->handle(['group' => 'woocommerce_sessions', 'dry_run' => false]);
            self::fail('A group Core does not expose must not be flushable.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.cache.not_exposed', $refusal->problemCode());
        }

        self::assertSame([], $cache->invalidated);
    }

    public function testAnInputTheSchemaWouldHaveRefusedIsAnInternalFault(): void
    {
        $handler = $this->handler($this->cacheHolding(), true);

        foreach (
            [
                'not an object',
                ['group' => 'joos_module_state'],
                ['group' => 'joos_module_state', 'dry_run' => 'yes'],
                ['all' => 'yes', 'dry_run' => false],
                ['dry_run' => false],
            ] as $input
        ) {
            try {
                $handler->handle($input);
                self::fail('An input the schema would have refused must be a fault.');
            } catch (ProblemException $fault) {
                self::assertSame('joos.internal', $fault->problemCode());
            }
        }
    }

    /**
     * A port holding one entry in each exposed group, so a flush of one can be shown
     * not to have touched the other.
     */
    private function cacheHolding(): RecordingCachePort
    {
        $cache = new RecordingCachePort();
        $cache->set('joos_module_state', 'a', 'kept');
        $cache->set('joos_idempotency', 'b', 'kept');

        return $cache;
    }

    private function handler(RecordingCachePort $cache, bool $enabled): CacheFlushHandler
    {
        return new CacheFlushHandler(
            new ExposedCacheGroups(['joos_module_state', 'joos_idempotency']),
            new CacheFlushGuard($enabled),
            $cache,
        );
    }
}
