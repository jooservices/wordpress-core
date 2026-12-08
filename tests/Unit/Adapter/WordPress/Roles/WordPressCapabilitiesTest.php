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
        RolesState::$capabilityFilter = null;
        RolesState::$denied = [];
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

    public function testAC1EachEffectiveCapabilityCarriesWhereItComesFrom(): void
    {
        $effective = (new WordPressCapabilities())->effectiveFor(3);

        self::assertSame(
            // edit_posts reaches user 3 through the editor role; manage_options was
            // granted on the user itself; publish_posts is in the role's map as false,
            // so it is not held at all.
            ['edit_posts' => 'role', 'manage_options' => 'user'],
            $effective,
        );
    }

    public function testAC1ACapabilityAFilterAddedIsMarkedAsComingFromAFilter(): void
    {
        RolesState::$capabilityFilter = static function (array $allcaps): array {
            $allcaps['use_widget'] = true;

            return $allcaps;
        };

        $effective = (new WordPressCapabilities())->effectiveFor(3);

        self::assertSame('filter', $effective['use_widget'] ?? null);
        self::assertSame('role', $effective['edit_posts'] ?? null);
    }

    public function testACapabilityAFilterTookAwayIsNotAnswered(): void
    {
        RolesState::$capabilityFilter = static function (array $allcaps): array {
            $allcaps['edit_posts'] = false;

            return $allcaps;
        };

        $effective = (new WordPressCapabilities())->effectiveFor(3);

        self::assertIsArray($effective);
        self::assertArrayNotHasKey('edit_posts', $effective);
    }

    public function testTheRoleNamesThemselvesAreNotReportedAsCapabilities(): void
    {
        // WordPress keeps the role names in the same maps as the capabilities.
        $effective = (new WordPressCapabilities())->effectiveFor(3);

        self::assertIsArray($effective);
        self::assertArrayNotHasKey('editor', $effective);
        self::assertArrayNotHasKey('bbp_keymaster', $effective);
    }

    public function testAUserTheSiteDoesNotHaveHasNoEffectiveCapabilities(): void
    {
        self::assertNull((new WordPressCapabilities())->effectiveFor(404));
    }

    public function testARoleTheSiteNoLongerDefinesContributesNothing(): void
    {
        // User 3 holds bbp_keymaster, which no longer exists as a role.
        $effective = (new WordPressCapabilities())->effectiveFor(3);

        self::assertSame(['edit_posts' => 'role', 'manage_options' => 'user'], $effective);
    }

    public function testAC2ACapabilityWordPressItselfRefusesIsNotAnswered(): void
    {
        // map_meta_cap denies some capabilities that sit in the role's map all the
        // same: manage_links while the links manager is off is the real example.
        RolesState::$denied = ['edit_posts'];

        self::assertSame(['manage_options' => 'user'], (new WordPressCapabilities())->effectiveFor(3));
    }

    public function testARoleNameStoredAmongAUsersOwnCapabilitiesIsNotOneOfThem(): void
    {
        // WordPress keeps a user's role names in the same map as the capabilities it
        // granted them directly, so the map alone cannot tell the two apart.
        RolesState::$ownCapabilities = [3 => ['editor' => true, 'manage_options' => true]];

        $effective = (new WordPressCapabilities())->effectiveFor(3);

        self::assertSame(['edit_posts' => 'role', 'manage_options' => 'user'], $effective);
    }

    public function testAFilterThatAnswersSomethingOtherThanAMapLeavesNothingHeld(): void
    {
        // A plugin that breaks the filter's contract must not be read as a capability
        // set: nothing is held rather than something invented.
        RolesState::$capabilityFilter = static fn (): string => 'not a map';

        self::assertSame([], (new WordPressCapabilities())->effectiveFor(3));
    }

    public function testACapabilityDeniedInTheRoleMapIsNotHeldThroughThatRole(): void
    {
        RolesState::$roles = [
            'editor' => ['name' => 'Editor', 'capabilities' => ['edit_posts' => false]],
        ];
        RolesState::$ownCapabilities = [3 => []];

        self::assertSame([], (new WordPressCapabilities())->effectiveFor(3));
    }

    public function testACapabilityDeniedOnTheUserItselfIsNotHeld(): void
    {
        RolesState::$ownCapabilities = [3 => ['manage_options' => false]];

        self::assertSame(['edit_posts' => 'role'], (new WordPressCapabilities())->effectiveFor(3));
    }

    public function testAUserWithNoRoleAtAllStillHoldsWhatWasGrantedDirectly(): void
    {
        // A user stripped of every role is what WordPress leaves behind when one is
        // removed, and the loop over roles then runs no iteration at all.
        RolesState::$members = [3 => []];
        RolesState::$ownCapabilities = [3 => ['manage_options' => true]];

        self::assertSame(['manage_options' => 'user'], (new WordPressCapabilities())->effectiveFor(3));
    }
}
