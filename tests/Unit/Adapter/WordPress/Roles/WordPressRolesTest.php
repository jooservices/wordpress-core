<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Roles;

use JOOservices\Core\Adapter\WordPress\Roles\WordPressRoles;
use JOOservices\Core\Tests\Unit\Fixtures\RolesState;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressRolesTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/roles.php';
        $GLOBALS['joos_options'] = [];
        RolesState::$wpRoles = null;
        RolesState::$roles = [
            'editor' => ['name' => 'Editor', 'capabilities' => ['edit_posts' => true, 'publish_posts' => false]],
        ];
        RolesState::$members = [3 => ['editor', 'bbp_keymaster'], 4 => ['editor'], 5 => ['subscriber']];
    }

    public function testItFindsARoleWithItsNameAndCapabilityMap(): void
    {
        $role = (new WordPressRoles())->find('editor');

        self::assertSame('Editor', $role?->name);
        self::assertSame(['edit_posts' => true, 'publish_posts' => false], $role->capabilities);
    }

    public function testARoleTheSiteDoesNotDefineIsNull(): void
    {
        self::assertNull((new WordPressRoles())->find('ghost'));
    }

    public function testItCreatesARoleAndAnswersItAsStored(): void
    {
        $role = (new WordPressRoles())->create('shop_helper', 'Shop helper', ['read' => true]);

        self::assertSame('shop_helper', $role?->slug);
        self::assertSame(['read' => true], $role->capabilities);
        self::assertSame('Shop helper', $role->name);
    }

    public function testASlugThatIsTakenIsNullAndTheExistingRoleIsUntouched(): void
    {
        self::assertNull((new WordPressRoles())->create('editor', 'Impostor', ['manage_options' => true]));
        self::assertSame(
            ['edit_posts' => true, 'publish_posts' => false],
            RolesState::$roles['editor']['capabilities'],
        );
    }

    public function testAGivenCapabilityMapIsTheWholeSetSoWhatItLeavesOutIsRemoved(): void
    {
        $role = (new WordPressRoles())->update('editor', null, ['publish_posts' => true, 'read' => true]);

        self::assertSame(['publish_posts' => true, 'read' => true], $role?->capabilities);
        self::assertSame('Editor', $role->name);
    }

    public function testANewNameIsStoredInTheRolesOptionAndTheCapabilitiesAreLeftAlone(): void
    {
        $role = (new WordPressRoles())->update('editor', 'Chief editor', null);

        self::assertSame('Chief editor', $role?->name);
        self::assertSame(['edit_posts' => true, 'publish_posts' => false], $role->capabilities);
        $stored = $GLOBALS['joos_options'];
        self::assertIsArray($stored);
        self::assertIsArray($stored['wp_user_roles']);
        self::assertIsArray($stored['wp_user_roles']['editor']);
        self::assertSame('Chief editor', $stored['wp_user_roles']['editor']['name']);
    }

    public function testUpdatingARoleTheSiteDoesNotDefineIsNullAndDefinesNothing(): void
    {
        self::assertNull((new WordPressRoles())->update('ghost', 'Ghost', ['read' => true]));
        self::assertArrayNotHasKey('ghost', RolesState::$roles);
    }

    public function testItDeletesTheRoleDefinition(): void
    {
        (new WordPressRoles())->delete('editor');

        self::assertArrayNotHasKey('editor', RolesState::$roles);
    }

    public function testItListsTheUsersWhoHoldTheRoleAsIntegers(): void
    {
        self::assertSame([3, 4], (new WordPressRoles())->holders('editor'));
        self::assertSame([], (new WordPressRoles())->holders('author'));
    }

    public function testItMovesUsersKeepingTheirOtherRolesAndSkipsOneThatIsGone(): void
    {
        $moved = (new WordPressRoles())->reassign([3, 4, 99], 'editor', 'subscriber');

        self::assertSame(2, $moved);
        self::assertSame(['bbp_keymaster', 'subscriber'], RolesState::$members[3]);
        self::assertSame(['subscriber'], RolesState::$members[4]);
        self::assertSame(['subscriber'], RolesState::$members[5]);
    }
}
