<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Roles\Role;
use JOOservices\Core\Roles\EffectiveCapabilitiesCache;
use JOOservices\Core\Roles\RoleDeleteHandler;
use PHPUnit\Framework\TestCase;

final class RoleDeleteHandlerTest extends TestCase
{
    public function testTheAdministratorRoleIsNeverDeletedWhateverTheCallerAsks(): void
    {
        // WordPress has no way back from this: nobody would be left who could create the
        // role again, from the admin screens or from this capability.
        $roles = new InMemoryRoles(
            [
                'administrator' => new Role('administrator', 'Administrator', ['manage_options' => true]),
                'subscriber' => new Role('subscriber', 'Subscriber', ['read' => true]),
            ],
            ['administrator' => [1]],
        );
        $handler = self::handler($roles);
        $asked = [['slug' => 'administrator'], ['slug' => 'administrator', 'reassign_to' => 'subscriber']];

        foreach ($asked as $input) {
            try {
                $handler->handle($input);
                self::fail('The administrator role was deleted.');
            } catch (ProblemException $refusal) {
                self::assertSame('joos.role.protected', $refusal->problemCode());
            }
        }

        self::assertNotNull($roles->find('administrator'));
    }

    public function testARoleNobodyHoldsIsDeletedWithNothingReassigned(): void
    {
        $roles = $this->site();

        $answer = (self::handler($roles))->handle(['slug' => 'unused']);

        self::assertSame(['slug' => 'unused', 'deleted' => true, 'reassigned' => 0, 'reassigned_to' => null], $answer);
        self::assertNull($roles->find('unused'));
    }

    public function testARoleUsersStillHoldIsRefusedWhenNoDestinationIsNamed(): void
    {
        $roles = $this->site();

        $this->assertRefused($roles, ['slug' => 'shop_helper'], 'joos.conflict');

        // The refusal left the role, and the users who hold it, as they were.
        self::assertNotNull($roles->find('shop_helper'));
        self::assertSame([], $roles->calls);
        self::assertSame([7, 9], $roles->holders('shop_helper'));
    }

    public function testNamingADestinationMovesTheUsersFirstAndReportsHowManyMoved(): void
    {
        $roles = $this->site();

        $answer = (self::handler($roles))->handle(['slug' => 'shop_helper', 'reassign_to' => 'subscriber']);

        self::assertSame(
            ['slug' => 'shop_helper', 'deleted' => true, 'reassigned' => 2, 'reassigned_to' => 'subscriber'],
            $answer,
        );
        // The users move before the role goes, so none is ever left holding a missing role.
        self::assertSame(['reassign:shop_helper>subscriber', 'delete:shop_helper'], $roles->calls);
        self::assertSame([7, 9], $roles->holders('subscriber'));
    }

    public function testADestinationNamedForARoleNobodyHoldsStillHasToExistAndMovesNobody(): void
    {
        $roles = $this->site();

        $answer = (self::handler($roles))->handle(['slug' => 'unused', 'reassign_to' => 'subscriber']);

        self::assertSame(
            ['slug' => 'unused', 'deleted' => true, 'reassigned' => 0, 'reassigned_to' => 'subscriber'],
            $answer,
        );
        self::assertSame(['delete:unused'], $roles->calls);
    }

    public function testADestinationThatDoesNotExistIsRefusedAndNobodyIsMoved(): void
    {
        $roles = $this->site();

        $this->assertRefused($roles, ['slug' => 'shop_helper', 'reassign_to' => 'ghost'], 'joos.validation_failed');

        self::assertSame([], $roles->calls);
        self::assertNotNull($roles->find('shop_helper'));
    }

    public function testADestinationThatIsTheRoleBeingDeletedIsRefused(): void
    {
        $roles = $this->site();

        $this->assertRefused(
            $roles,
            ['slug' => 'shop_helper', 'reassign_to' => 'shop_helper'],
            'joos.validation_failed',
        );

        self::assertSame([], $roles->calls);
    }

    public function testDeletingARoleDropsTheEffectiveAnswersItWasPartOf(): void
    {
        // Deleting a role takes capabilities away from everyone who held it, so an answer
        // cached before the deletion would report what nobody can do any more.
        $cache = new EffectiveCapabilitiesCache(new RecordingCachePort());
        $cache->remember(7, ['read' => 'role']);
        $roles = new InMemoryRoles(['editor' => new Role('editor', 'Editor', ['edit_posts' => true])]);

        self::handler($roles, $cache)->handle(['slug' => 'editor']);

        self::assertNull($cache->lookup(7));
    }

    public function testARefusedDeletionLeavesTheAnswersAsTheyWere(): void
    {
        // Nothing changed, so throwing the answers away would only make the next read
        // recompute for no reason.
        $cache = new EffectiveCapabilitiesCache(new RecordingCachePort());
        $cache->remember(7, ['read' => 'role']);
        $roles = new InMemoryRoles(
            ['editor' => new Role('editor', 'Editor', ['edit_posts' => true])],
            ['editor' => [1]],
        );

        try {
            self::handler($roles, $cache)->handle(['slug' => 'editor']);
            self::fail('A role users still hold was deleted with no destination named.');
        } catch (ProblemException) {
            self::assertSame(['read' => 'role'], $cache->lookup(7));
        }
    }

    public function testARoleThatDoesNotExistIsNotFound(): void
    {
        $roles = $this->site();

        $this->assertRefused($roles, ['slug' => 'ghost'], 'joos.not_found');
        $this->assertRefused($roles, ['slug' => 'ghost', 'reassign_to' => 'subscriber'], 'joos.not_found');

        self::assertSame([], $roles->calls);
    }

    private function site(): InMemoryRoles
    {
        return new InMemoryRoles(
            [
                'shop_helper' => new Role('shop_helper', 'Shop helper', ['read' => true]),
                'unused' => new Role('unused', 'Unused', []),
                'subscriber' => new Role('subscriber', 'Subscriber', ['read' => true]),
            ],
            ['shop_helper' => [7, 9]],
        );
    }

    /**
     * @param array<string, string> $input
     */
    private function assertRefused(InMemoryRoles $roles, array $input, string $code): void
    {
        try {
            (self::handler($roles))->handle($input);
            self::fail('The role was deleted when it should have been refused.');
        } catch (ProblemException $refusal) {
            self::assertSame($code, $refusal->problemCode());
        }
    }

    /**
     * The handler over a cache of its own, so each case starts with nothing remembered.
     */
    private static function handler(InMemoryRoles $roles, ?EffectiveCapabilitiesCache $cache = null): RoleDeleteHandler
    {
        return $cache === null
            ? new RoleDeleteHandler($roles, new EffectiveCapabilitiesCache(new RecordingCachePort()))
            : new RoleDeleteHandler($roles, $cache);
    }
}
