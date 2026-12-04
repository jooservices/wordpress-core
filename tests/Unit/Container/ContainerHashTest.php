<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container;

use JOOservices\Core\Container\ContainerHash;
use PHPUnit\Framework\TestCase;

final class ContainerHashTest extends TestCase
{
    public function testTheSameSetAlwaysProducesTheSameHash(): void
    {
        $modules = [['name' => 'core', 'version' => '0.1.0']];

        self::assertSame(ContainerHash::compute($modules), ContainerHash::compute($modules));
    }

    public function testTheOrderOfTheModulesDoesNotAffectTheHash(): void
    {
        $forward = [
            ['name' => 'core', 'version' => '0.1.0'],
            ['name' => 'jobs', 'version' => '1.2.0'],
        ];
        $reversed = array_reverse($forward);

        self::assertSame(ContainerHash::compute($forward), ContainerHash::compute($reversed));
    }

    public function testAddingAModuleChangesTheHash(): void
    {
        $single = [['name' => 'core', 'version' => '0.1.0']];
        $withJobs = [
            ['name' => 'core', 'version' => '0.1.0'],
            ['name' => 'jobs', 'version' => '1.2.0'],
        ];

        self::assertNotSame(ContainerHash::compute($single), ContainerHash::compute($withJobs));
    }

    public function testBumpingAVersionChangesTheHash(): void
    {
        $before = [['name' => 'core', 'version' => '0.1.0']];
        $after = [['name' => 'core', 'version' => '0.2.0']];

        self::assertNotSame(ContainerHash::compute($before), ContainerHash::compute($after));
    }

    public function testTheHashIsFixedLengthHex(): void
    {
        $hash = ContainerHash::compute([['name' => 'core', 'version' => '0.1.0']]);

        self::assertSame(16, strlen($hash));
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $hash);
    }

    public function testAnEmptyModuleSetStillProducesAStableHash(): void
    {
        self::assertSame(ContainerHash::compute([]), ContainerHash::compute([]));
        self::assertSame(16, strlen(ContainerHash::compute([])));
    }
}
