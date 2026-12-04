<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Contract;

use InvalidArgumentException;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use PHPUnit\Framework\TestCase;

final class CapabilityKeyTest extends TestCase
{
    public function testParsesAndRendersANameAndVersion(): void
    {
        $key = CapabilityKey::fromString('settings.get@v2');

        self::assertSame('settings.get', $key->name);
        self::assertSame(2, $key->version);
        self::assertSame('settings.get@v2', $key->toString());
    }

    public function testRejectsMalformedOrUnrepresentableKeys(): void
    {
        $invalidKeys = [
            '',
            'settings.get',
            'settings.get@v0',
            'settings.get@v01',
            'Settings.get@v1',
            'settings..get@v1',
            'settings.get@v999999999999999999999999999999999999',
        ];

        foreach ($invalidKeys as $invalidKey) {
            $refused = false;

            try {
                CapabilityKey::fromString($invalidKey);
            } catch (InvalidArgumentException) {
                $refused = true;
            }

            self::assertTrue($refused, sprintf('The key "%s" should have been refused.', $invalidKey));
        }
    }
}
