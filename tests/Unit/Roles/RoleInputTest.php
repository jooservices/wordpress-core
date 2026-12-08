<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Roles;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Roles\RoleInput;
use PHPUnit\Framework\TestCase;

final class RoleInputTest extends TestCase
{
    public function testAnInputThatIsNotAnObjectIsAnInternalFault(): void
    {
        $this->expectFault(static fn () => RoleInput::members('editor'));
    }

    public function testATextMemberThatIsMissingOrNotTextIsAnInternalFault(): void
    {
        $this->expectFault(static fn () => RoleInput::text([], 'slug'));
        $this->expectFault(static fn () => RoleInput::text(['slug' => 5], 'slug'));
        self::assertSame('editor', RoleInput::text(['slug' => 'editor'], 'slug'));
    }

    public function testAnOptionalTextMemberIsNullOnlyWhenItIsLeftOut(): void
    {
        self::assertNull(RoleInput::optionalText([], 'name'));
        self::assertSame('Ada', RoleInput::optionalText(['name' => 'Ada'], 'name'));
        $this->expectFault(static fn () => RoleInput::optionalText(['name' => null], 'name'));
    }

    public function testCapabilitiesAreNullWhenLeftOutAndAMapOtherwise(): void
    {
        self::assertNull(RoleInput::capabilities([]));
        self::assertSame([], RoleInput::capabilities(['capabilities' => []]));
        self::assertSame(
            ['edit_posts' => true, 'delete_posts' => false],
            RoleInput::capabilities(['capabilities' => ['edit_posts' => true, 'delete_posts' => false]]),
        );
        // PHP turns a numeric name into an integer key; the map keeps it as the name it was.
        self::assertSame(['5' => true], RoleInput::capabilities(['capabilities' => ['5' => true]]));
    }

    public function testCapabilitiesThatAreNotABooleanMapAreAnInternalFault(): void
    {
        $this->expectFault(static fn () => RoleInput::capabilities(['capabilities' => 'edit_posts']));
        $this->expectFault(static fn () => RoleInput::capabilities(['capabilities' => ['edit_posts' => 1]]));
    }

    private function expectFault(callable $call): void
    {
        try {
            $call();
            self::fail('The input was accepted.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.internal', $failure->problemCode());
        }
    }
}
