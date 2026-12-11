<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Admin;

use JOOservices\Core\Capability\Registry\CoreCapabilities;
use PHPUnit\Framework\TestCase;

/**
 * The admin application and the API must agree about who may do what.
 *
 * The application decides what to draw from a list of the policy each capability it uses
 * asks for. If that list named a different policy than a contract declares, the
 * application would draw a control the site refuses or hide one the caller may use, so the
 * list is read from its source and compared with the contracts it names. Every screen
 * derives the right it needs from the same list, so this one comparison covers them all.
 */
final class CapabilityPoliciesTest extends TestCase
{
    public function testEveryCapabilityTheApplicationUsesAsksForThePolicyItsContractDeclares(): void
    {
        $listed = $this->listed();
        self::assertNotSame([], $listed, 'The list of policies could not be read.');
        $declared = [];

        foreach (CoreCapabilities::contracts() as $contract) {
            $declared[$contract->key->toString()] = $contract->requiredPolicy->name;
        }

        foreach ($listed as $key => $policy) {
            self::assertArrayHasKey($key, $declared, $key . ' is not a capability Core registers.');
            self::assertSame($declared[$key], $policy, $key . ' asks for a different right in the application.');
        }
    }

    public function testTheListHoldsEveryCapabilityTheApplicationCalls(): void
    {
        self::assertSame(
            [
                'audit.list@v1',
                'capability.effective@v1',
                'capability.list@v1',
                'module.list@v1',
                'status.get@v1',
                'token.issue@v1',
                'token.list@v1',
                'token.revoke@v1',
            ],
            array_keys($this->listed()),
        );
    }

    /**
     * The policy each capability is listed with in the application's source.
     *
     * @return array<string, string>
     */
    private function listed(): array
    {
        $source = file_get_contents(dirname(__DIR__, 5) . '/js/admin-ui/availability.ts');
        self::assertIsString($source);
        $found = preg_match_all('/\'([a-z.]+@v[0-9]+)\':\s*\'([a-z_]+)\'/', $source, $matches, PREG_SET_ORDER);
        self::assertNotFalse($found);
        $policies = [];

        foreach ($matches as $match) {
            $policies[$match[1]] = $match[2];
        }

        return $policies;
    }
}
