<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Roles;

use JOOservices\Core\Adapter\WordPress\Roles\EffectiveCapabilitiesInvalidation;
use JOOservices\Core\Roles\EffectiveCapabilitiesCache;
use JOOservices\Core\Tests\Unit\Fixtures\AbilitiesProbe;
use JOOservices\Core\Tests\Unit\Roles\RecordingCachePort;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Core is not the only writer of who holds what, so the cached answer is dropped on
 * WordPress's own user events too.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EffectiveCapabilitiesInvalidationTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/wordpress-hooks.php';
        AbilitiesProbe::$actions = [];
    }

    public function testAC4ItListensToEveryWordPressEventThatChangesWhatAUserCanDo(): void
    {
        (new EffectiveCapabilitiesInvalidation(new EffectiveCapabilitiesCache(new RecordingCachePort())))->listen();

        self::assertSame(
            ['set_user_role', 'add_user_role', 'remove_user_role', 'profile_update', 'user_register', 'deleted_user'],
            array_column(AbilitiesProbe::$actions, 0),
        );
    }

    public function testAC4TheHookDropsEveryCachedAnswer(): void
    {
        $port = new RecordingCachePort();
        $cache = new EffectiveCapabilitiesCache($port);
        $cache->remember(7, ['read' => 'role']);
        (new EffectiveCapabilitiesInvalidation($cache))->listen();

        $hook = AbilitiesProbe::$actions[0][1] ?? null;
        self::assertIsCallable($hook);
        $hook();

        self::assertSame(['joos_effective_capabilities'], $port->invalidated);
        self::assertNull($cache->lookup(7));
    }
}
