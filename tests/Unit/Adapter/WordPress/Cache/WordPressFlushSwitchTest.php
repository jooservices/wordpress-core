<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Cache;

use JOOservices\Core\Adapter\WordPress\Cache\WordPressFlushSwitch;
use JOOservices\Core\Cache\CacheFlushGuard;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The deployment's answer as the adapter reads it. Each case runs in its own process,
 * because a constant cannot be unset once it is defined.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressFlushSwitchTest extends TestCase
{
    public function testAC1ASiteThatDefinedNothingDoesNotAllowFlushing(): void
    {
        self::assertFalse((new WordPressFlushSwitch())->enabled());
    }

    public function testTheAdapterAndCoreNameTheSameSwitch(): void
    {
        // The adapter spells the name itself, for the reason its comment gives, so this
        // holds the two spellings together.
        $spelled = (new ReflectionClass(WordPressFlushSwitch::class))->getConstant('SWITCH');

        self::assertSame(CacheFlushGuard::SWITCH, $spelled);
    }

    public function testAC1TheConstantSetToTrueAllowsIt(): void
    {
        define(CacheFlushGuard::SWITCH, true);

        self::assertTrue((new WordPressFlushSwitch())->enabled());
    }

    public function testATruthyValueThatIsNotTrueDoesNotAllowIt(): void
    {
        // A '1' left in wp-config.php is the kind of accident that must not empty a
        // busy site's cache, so only an exact true counts.
        define(CacheFlushGuard::SWITCH, '1');

        self::assertFalse((new WordPressFlushSwitch())->enabled());
    }
}
