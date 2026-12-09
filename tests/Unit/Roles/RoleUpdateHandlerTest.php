<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Roles\Role;
use JOOservices\Core\Roles\EffectiveCapabilitiesCache;
use JOOservices\Core\Roles\RoleUpdateHandler;
use PHPUnit\Framework\TestCase;

final class RoleUpdateHandlerTest extends TestCase
{
    public function testItRenamesTheRoleAndKeepsItsCapabilities(): void
    {
        $roles = new InMemoryRoles(['editor' => new Role('editor', 'Editor', ['edit_posts' => true])]);

        $answer = (self::handler($roles))->handle(['slug' => 'editor', 'name' => 'Chief editor']);

        self::assertSame(
            ['slug' => 'editor', 'name' => 'Chief editor', 'capabilities' => ['edit_posts' => true]],
            $answer,
        );
    }

    public function testItReplacesTheCapabilityMapAndKeepsTheName(): void
    {
        $roles = new InMemoryRoles(['editor' => new Role('editor', 'Editor', ['edit_posts' => true])]);

        $answer = (self::handler($roles))->handle(['slug' => 'editor', 'capabilities' => ['read' => true]]);

        self::assertSame(
            ['slug' => 'editor', 'name' => 'Editor', 'capabilities' => ['read' => true]],
            $answer,
        );
    }

    public function testARoleThatDoesNotExistIsNotFoundAndNothingIsCreated(): void
    {
        $roles = new InMemoryRoles();

        try {
            (self::handler($roles))->handle(['slug' => 'ghost', 'name' => 'Ghost']);
            self::fail('A role that does not exist was updated.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.not_found', $refusal->problemCode());
        }

        self::assertNull($roles->find('ghost'));
    }

    /**
     * The handler over a cache of its own, so each case starts with nothing remembered.
     */
    public function testReplacingTheCapabilitiesDropsTheEffectiveAnswers(): void
    {
        // The map it replaces is what everyone holding the role could do, so an answer
        // cached before the write would report the capabilities it just took away.
        $cache = new EffectiveCapabilitiesCache(new RecordingCachePort());
        $cache->remember(7, ['edit_posts' => 'role']);
        $roles = new InMemoryRoles(['editor' => new Role('editor', 'Editor', ['edit_posts' => true])]);

        self::handler($roles, $cache)->handle(['slug' => 'editor', 'capabilities' => ['read' => true]]);

        self::assertNull($cache->lookup(7));
    }

    public function testARefusedUpdateLeavesTheAnswersAsTheyWere(): void
    {
        $cache = new EffectiveCapabilitiesCache(new RecordingCachePort());
        $cache->remember(7, ['edit_posts' => 'role']);

        try {
            self::handler(new InMemoryRoles(), $cache)->handle(['slug' => 'ghost', 'name' => 'Ghost']);
            self::fail('A role the site does not have was updated.');
        } catch (ProblemException) {
            self::assertSame(['edit_posts' => 'role'], $cache->lookup(7));
        }
    }

    private static function handler(InMemoryRoles $roles, ?EffectiveCapabilitiesCache $cache = null): RoleUpdateHandler
    {
        return $cache === null
            ? new RoleUpdateHandler($roles, new EffectiveCapabilitiesCache(new RecordingCachePort()))
            : new RoleUpdateHandler($roles, $cache);
    }
}
