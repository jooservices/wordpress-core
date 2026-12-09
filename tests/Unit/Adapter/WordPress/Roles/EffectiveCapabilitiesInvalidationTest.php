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
            [
                'set_user_role',
                'add_user_role',
                'remove_user_role',
                'profile_update',
                'user_register',
                'deleted_user',
                // add_cap and remove_cap write these two stores and fire no user event.
                'added_user_meta',
                'updated_user_meta',
                'deleted_user_meta',
                'added_option',
                'updated_option',
                'deleted_option',
            ],
            array_column(AbilitiesProbe::$actions, 0),
        );
    }

    public function testAWriteOfTheUsersOwnCapabilityMapDropsTheAnswer(): void
    {
        // WP_User::add_cap writes the map as meta and fires no user event, so a site that
        // grants a capability that way would otherwise keep answering from the old map.
        $port = new RecordingCachePort();
        $cache = new EffectiveCapabilitiesCache($port);
        $invalidation = new EffectiveCapabilitiesInvalidation($cache);

        $invalidation->forgetMeta(12, 7, 'wp_capabilities');

        self::assertSame(['joos_effective_capabilities'], $port->invalidated);
    }

    public function testAnotherMetaKeyOfTheSameUserIsLeftAlone(): void
    {
        // Dropping the group on every meta write would throw the answer away whenever
        // anything at all was saved about a user.
        $port = new RecordingCachePort();
        $invalidation = new EffectiveCapabilitiesInvalidation(new EffectiveCapabilitiesCache($port));

        $invalidation->forgetMeta(12, 7, 'last_login');
        $invalidation->forgetMeta(12, 7, null);

        self::assertSame([], $port->invalidated);
    }

    public function testAWriteOfTheSitesRolesDropsTheAnswer(): void
    {
        // A role's own add_cap and remove_cap write this option and nothing else.
        $port = new RecordingCachePort();
        $invalidation = new EffectiveCapabilitiesInvalidation(new EffectiveCapabilitiesCache($port));

        $invalidation->forgetOption('wp_user_roles');

        self::assertSame(['joos_effective_capabilities'], $port->invalidated);
    }

    public function testAnotherOptionOfTheSiteIsLeftAlone(): void
    {
        $port = new RecordingCachePort();
        $invalidation = new EffectiveCapabilitiesInvalidation(new EffectiveCapabilitiesCache($port));

        $invalidation->forgetOption('blogdescription');
        $invalidation->forgetOption(7);

        self::assertSame([], $port->invalidated);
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
