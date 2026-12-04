<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel;

use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Kernel\KernelBootRegistrar;
use JOOservices\Core\Kernel\KernelBootRegistrarResolver;
use LogicException;
use PHPUnit\Framework\TestCase;

final class KernelBootRegistrarResolverTest extends TestCase
{
    public function testItResolvesThePlatformRegistrarFromTheContainer(): void
    {
        $container = new RuntimeContainer([
            new ServiceDefinition(
                KernelBootRegistrar::class,
                'JOOservices\\Core\\Adapter\\WordPress\\Admin\\WordPressKernelRegistrar',
            ),
        ]);

        self::assertInstanceOf(KernelBootRegistrar::class, (new KernelBootRegistrarResolver())->resolve($container));
    }

    public function testItRejectsAnInvalidPlatformRegistrar(): void
    {
        $container = new RuntimeContainer([
            new ServiceDefinition(KernelBootRegistrar::class, \stdClass::class),
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The service graph has no valid kernel boot registrar.');
        (new KernelBootRegistrarResolver())->resolve($container);
    }
}
