<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cache;

use JOOservices\Core\Cache\ExposedCacheGroups;
use JOOservices\Core\Container\CoreServiceGraph;
use JOOservices\Core\Persistence\Migration\CoreTables;
use JOOservices\Core\Roles\EffectiveCapabilitiesCache;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * What Core itself puts on the cache allowlist.
 *
 * The list decides which groups the cache capabilities will answer for, so a group
 * added to it is a product decision and not a detail. This test holds the one rule the
 * list must never break: a group that answers for a credential is not inspectable from
 * outside, whatever policy the caller holds.
 */
final class ExposedCacheGroupsOfCoreTest extends TestCase
{
    public function testTheCacheGroupOfTheTokenRepositoryIsNotExposed(): void
    {
        $exposed = self::exposedGroups();
        // Read from the table declaration rather than written out here, so renaming the
        // token table cannot quietly take its group off this test's radar.
        self::assertNotContains(
            CoreTables::TOKENS,
            $exposed,
            'A cache group named after the token table would hold a credential record keyed by'
            . ' the hash of the token: exposing it would let a caller read one and write a'
            . ' forged one the next authentication believes.',
        );
    }

    public function testTheCacheGroupOfTheEffectiveCapabilityReadIsNotExposed(): void
    {
        $exposed = self::exposedGroups();
        // Read from the class rather than written out here, so renaming its group cannot
        // quietly take it off this test's radar.
        $effective = (new ReflectionClass(EffectiveCapabilitiesCache::class))->getConstant('GROUP');

        self::assertIsString($effective);
        self::assertNotContains(
            $effective,
            $exposed,
            'An entry of this group is a full statement of what one user may do. Exposing it'
            . ' would let a caller read another user\'s capabilities without list_users, and'
            . ' write an answer the next authorization read believes.',
        );
    }

    public function testEveryExposedGroupIsOneOfCoreSOwn(): void
    {
        foreach (self::exposedGroups() as $group) {
            self::assertStringStartsWith('joos_', $group);
        }
    }

    /**
     * The groups the container will give the capabilities.
     *
     * @return list<string>
     */
    private static function exposedGroups(): array
    {
        foreach (CoreServiceGraph::definitions()['services'] as $service) {
            if ($service->id !== ExposedCacheGroups::class) {
                continue;
            }

            $groups = $service->arguments[0] ?? null;
            self::assertIsArray($groups);

            /** @var list<string> $groups */
            return $groups;
        }

        self::fail('The container declares no exposed cache groups.');
    }
}
