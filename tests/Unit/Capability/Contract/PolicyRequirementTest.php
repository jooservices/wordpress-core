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

    public function testRejectsAnEmptyOrPaddedPolicyIdentifier(): void
    {
        // A padded name used to be accepted and stored padded, so the stored value
        // disagreed with the name every later equality check would compare.
        foreach (['', '   ', ' settings.read', "settings.read\t", "\nsettings.read"] as $name) {
            $refused = false;

            try {
                new PolicyRequirement($name);
            } catch (InvalidArgumentException) {
                $refused = true;
            }

            self::assertTrue(
                $refused,
                sprintf('The policy identifier %s should have been refused.', var_export($name, true)),
            );
        }
    }
}
