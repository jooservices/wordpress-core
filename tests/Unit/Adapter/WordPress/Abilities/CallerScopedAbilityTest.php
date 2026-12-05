<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Abilities;

use JOOservices\Core\Adapter\WordPress\Abilities\CallerScopedAbility;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use WP_Ability;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CallerScopedAbilityTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/AbilitiesProbe.php';
        require_once __DIR__ . '/../../../Fixtures/wordpress-hooks.php';
        require_once __DIR__ . '/../../../Fixtures/wordpress-abilities.php';
    }

    public function testACallerWhoMayUseTheAbilityStillSeesItInRest(): void
    {
        $ability = $this->ability(showInRest: true, permitted: true);

        self::assertInstanceOf(WP_Ability::class, $ability);
        self::assertTrue($ability->get_meta_item('show_in_rest'));
        self::assertTrue($ability->get_meta()['show_in_rest']);
    }

    public function testACallerWhoMayNotUseTheAbilityDoesNotSeeItInRestByAnyAccessor(): void
    {
        $ability = $this->ability(showInRest: true, permitted: false);

        self::assertFalse($ability->get_meta_item('show_in_rest'));
        self::assertFalse($ability->get_meta()['show_in_rest']);
    }

    public function testAnAbilityNotShownInRestIsNotAskedAboutTheCaller(): void
    {
        $asked = 0;
        $ability = new CallerScopedAbility('joos/x-v1', [
            'meta' => ['show_in_rest' => false],
            'permission_callback' => static function () use (&$asked): bool {
                ++$asked;

                return true;
            },
        ]);

        self::assertFalse($ability->get_meta_item('show_in_rest'));
        self::assertFalse($ability->get_meta()['show_in_rest']);
        self::assertSame(0, $asked);
    }

    public function testOtherMetaIsLeftAlone(): void
    {
        $ability = $this->ability(showInRest: true, permitted: false);

        self::assertSame(['readonly' => true], $ability->get_meta_item('annotations'));
        self::assertSame('fallback', $ability->get_meta_item('missing', 'fallback'));
    }

    public function testADeniedPermissionThatIsAnErrorIsTreatedAsDenied(): void
    {
        $ability = new CallerScopedAbility('joos/x-v1', [
            'meta' => ['show_in_rest' => true],
            'permission_callback' => static fn (): \WP_Error => new \WP_Error('denied', 'Denied.'),
        ]);

        self::assertFalse($ability->get_meta_item('show_in_rest'));
    }

    private function ability(bool $showInRest, bool $permitted): CallerScopedAbility
    {
        return new CallerScopedAbility('joos/x-v1', [
            'meta' => ['show_in_rest' => $showInRest, 'annotations' => ['readonly' => true]],
            'permission_callback' => static fn (): bool => $permitted,
        ]);
    }
}
