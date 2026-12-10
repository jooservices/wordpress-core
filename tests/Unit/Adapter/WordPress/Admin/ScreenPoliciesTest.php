<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Admin;

use JOOservices\Core\Capability\Registry\CoreCapabilities;
use PHPUnit\Framework\TestCase;

/**
 * A screen of the admin application and the API it reads must ask for the same right.
 *
 * The application hides a screen from a caller who lacks the policy the screen names, and
 * the API refuses the same caller the capability behind it. If the two named different
 * policies the application would either offer a screen whose data the site refuses or
 * hide one the caller may use, so the registry of screens is read from its source and
 * compared with the contracts it points at.
 */
final class ScreenPoliciesTest extends TestCase
{
    public function testEachScreenNamesThePolicyOfTheCapabilityItReads(): void
    {
        $screens = $this->screens();
        self::assertNotSame([], $screens, 'The registry of screens could not be read.');
        $policies = [];

        foreach (CoreCapabilities::contracts() as $contract) {
            $policies[$contract->key->toString()] = $contract->requiredPolicy->name;
        }

        foreach ($screens as $id => $screen) {
            if ($screen['reads'] === null) {
                self::assertNull($screen['requires'], 'The ' . $id . ' screen reads nothing yet asks for a right.');

                continue;
            }

            self::assertArrayHasKey(
                $screen['reads'],
                $policies,
                'The ' . $id . ' screen reads an unknown capability.',
            );
            self::assertSame(
                $policies[$screen['reads']],
                $screen['requires'],
                'The ' . $id . ' screen asks for a different right than ' . $screen['reads'] . ' requires.',
            );
        }
    }

    public function testTheRegistryHoldsTheScreensThatShip(): void
    {
        self::assertSame(
            ['overview', 'status', 'modules', 'audit', 'tokens'],
            array_keys($this->screens()),
        );
    }

    /**
     * The screens of the application as its registry declares them.
     *
     * @return array<string, array{requires: string|null, reads: string|null}>
     */
    private function screens(): array
    {
        $source = file_get_contents(dirname(__DIR__, 5) . '/js/admin-ui/screens.tsx');
        self::assertIsString($source);
        $found = preg_match_all(
            '/id:\s*\'([a-z-]+)\',\s*title:[^\n]*\n'
            . '\s*requires:\s*(null|\'[a-z_]+\'),\s*reads:\s*(null|\'[a-z.@0-9_]+\')/',
            $source,
            $matches,
            PREG_SET_ORDER,
        );
        self::assertNotFalse($found);
        $screens = [];

        foreach ($matches as $match) {
            $screens[$match[1]] = [
                'requires' => $match[2] === 'null' ? null : trim($match[2], "'"),
                'reads' => $match[3] === 'null' ? null : trim($match[3], "'"),
            ];
        }

        return $screens;
    }
}
