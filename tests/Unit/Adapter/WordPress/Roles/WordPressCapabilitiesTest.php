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
        RolesState::$superAdmins = [];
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

    public function testAC1ACapabilityGrantedOnlyWhenItIsAskedAboutIsStillHeld(): void
    {
        // A plugin that answers user_has_cap for one capability at a time grants nothing
        // in a map asked with no capability in question. Such a grant is still held, so
        // the answer is what user_can says and not what that map happened to show.
        RolesState::$capabilityFilter = static function (array $allcaps, array $caps): array {
            if (($caps[0] ?? null) === 'publish_posts') {
                $allcaps['publish_posts'] = true;
            }

            return $allcaps;
        };

        $effective = (new WordPressCapabilities())->effectiveFor(3);

        self::assertSame('filter', $effective['publish_posts'] ?? null);
        self::assertSame('role', $effective['edit_posts'] ?? null);
    }

    public function testASuperAdministratorWithNoRoleHereStillHoldsWhatTheSiteDefinesAndWordPressGrants(): void
    {
        // On a network a super administrator may hold no role on this site at all, and
        // WordPress still grants it manage_options: has_cap answers it before any map is
        // read. A list built from the maps would leave out every right it has, and a screen
        // that asked this list would hide everything from the person who may do everything.
        RolesState::$roles['administrator'] = [
            'name' => 'Administrator',
            'capabilities' => ['manage_options' => true, 'activate_plugins' => true],
        ];
        RolesState::$members[9] = [];
        RolesState::$superAdmins = [9];

        $effective = (new WordPressCapabilities())->effectiveFor(9);

        self::assertSame('filter', $effective['manage_options'] ?? null);
        self::assertSame('filter', $effective['activate_plugins'] ?? null);
        self::assertSame('filter', $effective['edit_posts'] ?? null);
    }

    public function testASuperAdministratorIsStillRefusedWhatWordPressItselfDenies(): void
    {
        RolesState::$members[9] = [];
        RolesState::$superAdmins = [9];
        RolesState::$denied = ['edit_posts'];

        $effective = (new WordPressCapabilities())->effectiveFor(9);

        self::assertArrayNotHasKey('edit_posts', $effective ?? []);
    }

    public function testASuperAdministratorOfASiteThatDefinesNoCapabilityHoldsNoneToReport(): void
    {
        // Nothing is invented for a super administrator: the names asked about are the
        // ones the site defines, so a site that defines none, or a role that grants none,
        // yields nothing to ask about.
        RolesState::$roles = ['empty' => ['name' => 'Empty', 'capabilities' => []]];
        RolesState::$members[9] = [];
        RolesState::$superAdmins = [9];
        $effective = (new WordPressCapabilities())->effectiveFor(9);

        self::assertSame([], $effective);

        RolesState::$wpRoles = null;
        RolesState::$roles = [];
        self::assertSame([], (new WordPressCapabilities())->effectiveFor(9));
    }

    public function testAUserWhoIsNotASuperAdministratorGainsNothingFromRolesTheyDoNotHold(): void
    {
        RolesState::$roles['administrator'] = [
            'name' => 'Administrator',
            'capabilities' => ['manage_options' => true],
        ];

        $effective = (new WordPressCapabilities())->effectiveFor(4);

        self::assertArrayNotHasKey('manage_options', $effective ?? []);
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
        // A plugin that is gone leaves its role name on the users who held it. The site
        // no longer defines it, so it grants nothing and the rest of the answer stands.
        RolesState::$members[3] = ['editor', 'bbp_keymaster'];

        $effective = (new WordPressCapabilities())->effectiveFor(3);

        self::assertSame(['edit_posts' => 'role', 'manage_options' => 'user'], $effective);
    }

    public function testAUserWithNoRoleAtAllStillAnswersWhatIsTheirOwn(): void
    {
        // A user can hold capabilities with no role behind them, and WordPress keeps
        // answering for them: the read has nothing to collect from roles and the whole
        // answer comes from the user's own map.
        RolesState::$members[5] = [];
        RolesState::$ownCapabilities[5] = ['manage_options' => true];

        self::assertSame(['manage_options' => 'user'], (new WordPressCapabilities())->effectiveFor(5));
    }

    public function testARoleThatGrantsNothingContributesNothing(): void
    {
        // A role whose map is empty is a role the site defines and that holds nothing;
        // it is not the same as a role the site no longer defines.
        RolesState::$roles['greeter'] = ['name' => 'Greeter', 'capabilities' => []];
        RolesState::$members[6] = ['greeter'];
        RolesState::$ownCapabilities[6] = ['manage_options' => true];

        self::assertSame(['manage_options' => 'user'], (new WordPressCapabilities())->effectiveFor(6));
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
