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
    private static function handler(InMemoryRoles $roles): RoleUpdateHandler
    {
        return new RoleUpdateHandler($roles, new EffectiveCapabilitiesCache(new RecordingCachePort()));
    }
}
