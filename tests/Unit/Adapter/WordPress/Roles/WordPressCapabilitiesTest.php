<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Roles;

use JOOservices\Core\Adapter\WordPress\Roles\WordPressCapabilities;
use JOOservices\Core\Tests\Unit\Fixtures\RolesState;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressCapabilitiesTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/roles.php';
        $GLOBALS['joos_options'] = [];
        RolesState::$wpRoles = null;
        RolesState::$roles = [
            'editor' => ['name' => 'Editor', 'capabilities' => ['edit_posts' => true, 'publish_posts' => false]],
        ];
        RolesState::$members = [3 => ['editor'], 4 => ['subscriber']];
        RolesState::$ownCapabilities = [3 => ['manage_options' => true]];
    }

    public function testARoleHoldsWhatItsMapGrants(): void
    {
        $capabilities = new WordPressCapabilities();

        self::assertTrue($capabilities->roleHas('editor', 'edit_posts'));
        // A capability present in the map but set to false is not held.
        self::assertFalse($capabilities->roleHas('editor', 'publish_posts'));
        self::assertFalse($capabilities->roleHas('editor', 'manage_options'));
    }

    public function testARoleTheSiteDoesNotDefineIsNull(): void
    {
        self::assertNull((new WordPressCapabilities())->roleHas('ghost', 'edit_posts'));
    }

    public function testGrantingAndRevokingOnARoleGoesThroughWordPress(): void
    {
        $capabilities = new WordPressCapabilities();

        $capabilities->grantToRole('editor', 'publish_posts');
        self::assertTrue($capabilities->roleHas('editor', 'publish_posts'));

        $capabilities->revokeFromRole('editor', 'publish_posts');
        self::assertFalse($capabilities->roleHas('editor', 'publish_posts'));
    }

    public function testWritingToARoleTheSiteDoesNotHaveDoesNothing(): void
    {
        $capabilities = new WordPressCapabilities();

        $capabilities->grantToRole('ghost', 'edit_posts');
        $capabilities->revokeFromRole('ghost', 'edit_posts');

        self::assertArrayNotHasKey('ghost', RolesState::$roles);
    }

    public function testAUsersOwnCapabilityIsTheirsAndTheirRolesAreNot(): void
    {
        $capabilities = new WordPressCapabilities();

        self::assertTrue($capabilities->userHasOfTheirOwn(3, 'manage_options'));
        // edit_posts reaches user 3 through the editor role, so it is not their own and
        // cannot be revoked from them.
        self::assertFalse($capabilities->userHasOfTheirOwn(3, 'edit_posts'));
    }

    public function testAUserTheSiteDoesNotHaveIsNull(): void
    {
        self::assertNull((new WordPressCapabilities())->userHasOfTheirOwn(404, 'edit_posts'));
    }

    public function testGrantingAndRevokingOnAUserTouchesOnlyThatUser(): void
    {
        $capabilities = new WordPressCapabilities();

        $capabilities->grantToUser(4, 'edit_posts');
        self::assertTrue($capabilities->userHasOfTheirOwn(4, 'edit_posts'));
        self::assertFalse($capabilities->roleHas('editor', 'manage_options'));

        $capabilities->revokeFromUser(4, 'edit_posts');
        self::assertFalse($capabilities->userHasOfTheirOwn(4, 'edit_posts'));
    }

    public function testWritingToAUserTheSiteDoesNotHaveDoesNothing(): void
    {
        $capabilities = new WordPressCapabilities();

        $capabilities->grantToUser(404, 'edit_posts');
        $capabilities->revokeFromUser(404, 'edit_posts');

        self::assertArrayNotHasKey(404, RolesState::$ownCapabilities);
    }
}
