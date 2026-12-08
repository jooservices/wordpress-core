<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container;

use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Container\ModuleServices;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Clock;
use PHPUnit\Framework\TestCase;

final class ModuleServicesTest extends TestCase
{
    public function testNoModuleServiceAddsNothing(): void
    {
        self::assertSame([], ModuleServices::accepted([]));
    }

    public function testACoreIdAndARepeatedModuleIdAreLeftOut(): void
    {
        $clock = new ServiceDefinition(Clock::class, Clock::class);
        $again = new ServiceDefinition(Clock::class, Clock::class);
        $other = new ServiceDefinition('sample.other', Clock::class);
        $collision = new ServiceDefinition(CapabilityRegistry::class, Clock::class);

        self::assertSame([$clock, $other], ModuleServices::accepted([$clock, $collision, $again, $other]));
    }
}
