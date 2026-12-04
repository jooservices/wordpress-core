<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container;

use JOOservices\Core\Container\AliasDefinition;
use JOOservices\Core\Container\NotFoundException;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Container\ServiceReference;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Bundle;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Clock;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Greeter;
use JOOservices\Core\Tests\Unit\Container\Fixtures\ScalarFactory;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Widget;
use JOOservices\Core\Tests\Unit\Container\Fixtures\WidgetFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class RuntimeContainerTest extends TestCase
{
    public function testItResolvesConstructorArgumentsAndSharesServices(): void
    {
        $container = new RuntimeContainer([
            new ServiceDefinition(Clock::class, Clock::class),
            new ServiceDefinition(Greeter::class, Greeter::class, [
                new ServiceReference(Clock::class),
                'joos-site',
            ]),
        ]);

        $greeter = $container->get(Greeter::class);

        self::assertInstanceOf(ContainerInterface::class, $container);
        self::assertInstanceOf(Greeter::class, $greeter);
        self::assertSame('joos-site', $greeter->siteName);
        self::assertSame($container->get(Clock::class), $greeter->clock);
        self::assertSame($greeter, $container->get(Greeter::class));
    }

    public function testItSupportsAliasesAndNonSharedServices(): void
    {
        $container = new RuntimeContainer(
            [new ServiceDefinition(Clock::class, Clock::class, [], null, false)],
            [new AliasDefinition('clock', Clock::class)],
        );

        self::assertTrue($container->has('clock'));
        self::assertNotSame($container->get(Clock::class), $container->get(Clock::class));
        self::assertNotSame($container->get('clock'), $container->get('clock'));
    }

    public function testItResolvesFactoriesAndNestedArguments(): void
    {
        $container = new RuntimeContainer([
            new ServiceDefinition(Clock::class, Clock::class),
            new ServiceDefinition(Bundle::class, Bundle::class, [[
                'first',
                new ServiceReference(Clock::class),
            ]]),
            new ServiceDefinition(
                Widget::class,
                Widget::class,
                ['static-widget'],
                [WidgetFactory::class, 'make'],
            ),
            new ServiceDefinition(WidgetFactory::class, WidgetFactory::class),
            new ServiceDefinition(
                'instance-widget',
                Widget::class,
                ['instance-widget'],
                [new ServiceReference(WidgetFactory::class), 'create'],
            ),
        ]);

        $bundle = $container->get(Bundle::class);
        $staticWidget = $container->get(Widget::class);
        $instanceWidget = $container->get('instance-widget');

        self::assertInstanceOf(Bundle::class, $bundle);
        self::assertSame('first', $bundle->items[0]);
        self::assertSame($container->get(Clock::class), $bundle->items[1]);
        self::assertInstanceOf(Widget::class, $staticWidget);
        self::assertInstanceOf(Widget::class, $instanceWidget);
        self::assertSame('static-widget', $staticWidget->label);
        self::assertSame('instance-widget', $instanceWidget->label);
    }

    public function testAnUnknownIdIsAbsentAndThrows(): void
    {
        $container = new RuntimeContainer([]);

        self::assertFalse($container->has('joos.missing'));

        $this->expectException(NotFoundException::class);
        $container->get('joos.missing');
    }

    public function testItRefusesMissingServiceClassesAndUncallableFactories(): void
    {
        $missingClass = new RuntimeContainer([
            new ServiceDefinition('missing', 'JOOservices\\Core\\MissingService'),
        ]);
        try {
            $missingClass->get('missing');
            self::fail('A missing service class should be refused.');
        } catch (\UnexpectedValueException $exception) {
            self::assertSame('A service definition class must be loadable.', $exception->getMessage());
        }

        $uncallableFactory = new RuntimeContainer([
            new ServiceDefinition('uncallable', Widget::class, [], [Widget::class, 'missing']),
        ]);
        try {
            $uncallableFactory->get('uncallable');
            self::fail('An uncallable service factory should be refused.');
        } catch (\UnexpectedValueException $exception) {
            self::assertSame('A service factory must be callable.', $exception->getMessage());
        }

        $scalarFactory = new RuntimeContainer([
            new ServiceDefinition('scalar', Widget::class, [], [ScalarFactory::class, 'make']),
        ]);
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('A container factory must return an object.');
        $scalarFactory->get('scalar');
    }
}
