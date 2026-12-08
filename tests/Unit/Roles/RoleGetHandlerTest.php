<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Roles\Role;
use JOOservices\Core\Roles\RoleGetHandler;
use PHPUnit\Framework\TestCase;

final class RoleGetHandlerTest extends TestCase
{
    public function testItAnswersTheRoleWithItsCapabilityMap(): void
    {
        $roles = new InMemoryRoles(['editor' => new Role('editor', 'Editor', ['edit_posts' => true])]);

        self::assertSame(
            ['slug' => 'editor', 'name' => 'Editor', 'capabilities' => ['edit_posts' => true]],
            (new RoleGetHandler($roles))->handle(['slug' => 'editor']),
        );
    }

    public function testARoleThatDoesNotExistIsNotFound(): void
    {
        try {
            (new RoleGetHandler(new InMemoryRoles()))->handle(['slug' => 'ghost']);
            self::fail('A role that does not exist was answered.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.not_found', $refusal->problemCode());
        }
    }
}
