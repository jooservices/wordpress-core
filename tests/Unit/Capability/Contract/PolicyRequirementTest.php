<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Contract;

use InvalidArgumentException;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use PHPUnit\Framework\TestCase;

final class PolicyRequirementTest extends TestCase
{
    public function testKeepsTheRequiredPolicyIdentifier(): void
    {
        self::assertSame('settings.read', (new PolicyRequirement('settings.read'))->name);
    }

    public function testRejectsAnEmptyPolicyIdentifier(): void
    {
        foreach (['', '   '] as $name) {
            $refused = false;

            try {
                new PolicyRequirement($name);
            } catch (InvalidArgumentException) {
                $refused = true;
            }

            self::assertTrue($refused, 'An empty policy identifier should have been refused.');
        }
    }
}
