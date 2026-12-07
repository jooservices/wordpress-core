<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\OpenApi;

use JOOservices\Core\OpenApi\ParityGate;
use PHPUnit\Framework\TestCase;

final class ParityGateTest extends TestCase
{
    public function testPassesWhenEveryMarkedCapabilityIsRegistered(): void
    {
        $gate = new ParityGate(['settings.get@v1']);

        self::assertSame(
            [],
            $gate->failures([Fixtures::contract('settings.get@v1', abilities: true)]),
        );
    }

    public function testFailsNamingTheCapabilityThatIsMarkedButNotRegistered(): void
    {
        $gate = new ParityGate([]);

        self::assertSame(
            ['Capability "settings.get@v1" is marked for Abilities exposure but is not registered.'],
            $gate->failures([Fixtures::contract('settings.get@v1', abilities: true)]),
        );
    }

    public function testACapabilityWithoutAbilitiesExposureIsNotChecked(): void
    {
        $gate = new ParityGate([]);

        self::assertSame([], $gate->failures([Fixtures::contract('settings.get@v1', abilities: false)]));
    }

    public function testARegisteredKeyWithoutTheExposureFlagDoesNotHideAnotherFailure(): void
    {
        $gate = new ParityGate(['settings.get@v1']);

        self::assertSame(
            ['Capability "settings.write@v1" is marked for Abilities exposure but is not registered.'],
            $gate->failures([
                Fixtures::contract('settings.get@v1', abilities: true),
                Fixtures::contract('settings.write@v1', abilities: true),
            ]),
        );
    }
}
