<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Roles\Role;
use JOOservices\Core\Roles\RoleCreateHandler;
use PHPUnit\Framework\TestCase;

final class RoleCreateHandlerTest extends TestCase
{
    public function testItDefinesTheRoleAndAnswersItAsStored(): void
    {
        $roles = new InMemoryRoles();

        $answer = (new RoleCreateHandler($roles))->handle([
            'slug' => 'shop_helper',
            'name' => 'Shop helper',
            'capabilities' => ['read' => true, 'edit_posts' => false],
        ]);

        self::assertSame(
            [
                'slug' => 'shop_helper',
                'name' => 'Shop helper',
                'capabilities' => ['read' => true, 'edit_posts' => false],
            ],
            $answer,
        );
        self::assertSame(['create:shop_helper'], $roles->calls);
    }

    public function testCapabilitiesLeftOutMeanARoleThatGrantsNothing(): void
    {
        $roles = new InMemoryRoles();

        (new RoleCreateHandler($roles))->handle(['slug' => 'empty', 'name' => 'Empty']);

        self::assertSame([], $roles->find('empty')?->capabilities);
    }

    public function testASlugThatIsTakenIsAConflictAndTheExistingRoleIsLeftAlone(): void
    {
        $existing = new Role('editor', 'Editor', ['edit_posts' => true]);
        $roles = new InMemoryRoles(['editor' => $existing]);

        try {
            (new RoleCreateHandler($roles))->handle(['slug' => 'editor', 'name' => 'Other', 'capabilities' => []]);
            self::fail('A role that exists was created again.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.conflict', $refusal->problemCode());
        }

        self::assertSame($existing, $roles->find('editor'));
    }
}
