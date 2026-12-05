<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Abilities;

use JOOservices\Core\Adapter\WordPress\Abilities\AbilityName;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AbilityNameTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function keys(): array
    {
        return [
            'dotted name' => ['profile.get@v1', 'joos/profile-get-v1'],
            'underscore and hyphen' => ['site_options-read@v12', 'joos/site-options-read-v12'],
            'plain' => ['ping@v2', 'joos/ping-v2'],
        ];
    }

    #[DataProvider('keys')]
    public function testTheKeyBecomesAWordPressAbilityName(string $key, string $expected): void
    {
        $name = AbilityName::for(CapabilityKey::fromString($key));

        self::assertSame($expected, $name);
        // The pattern WordPress itself enforces on every ability name.
        self::assertSame(1, preg_match('/^[a-z0-9-]+\/[a-z0-9-]+$/', $name));
    }

    public function testTheVersionIsPartOfTheNameSoTwoVersionsCanBothBeExposed(): void
    {
        self::assertNotSame(
            AbilityName::for(CapabilityKey::fromString('profile.get@v1')),
            AbilityName::for(CapabilityKey::fromString('profile.get@v2')),
        );
    }
}
