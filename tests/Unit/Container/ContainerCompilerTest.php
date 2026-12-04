<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container;

use JOOservices\Core\Container\AliasDefinition;
use JOOservices\Core\Container\ContainerCompiler;
use JOOservices\Core\Container\NotFoundException;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Container\ServiceReference;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Bundle;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Clock;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Greeter;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Widget;
use JOOservices\Core\Tests\Unit\Container\Fixtures\WidgetFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ContainerCompilerTest extends TestCase
{
    private const NAMESPACE = 'JOOservices\\Core\\Tests\\Unit\\Container\\Generated';

    private string $dir;

    private static int $counter = 0;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/joos-container-compiler-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*.php') ?: []);
        rmdir($this->dir);
    }

    public function testItResolvesAConstructorInjectedGraph(): void
    {
        $container = $this->load([
            new ServiceDefinition(Clock::class, Clock::class),
            new ServiceDefinition(Greeter::class, Greeter::class, [
                new ServiceReference(Clock::class),
                'joos-site',
            ]),
        ]);

        $greeter = $container->get(Greeter::class);

        self::assertInstanceOf(Greeter::class, $greeter);
        self::assertInstanceOf(Clock::class, $greeter->clock);
        self::assertSame('joos-site', $greeter->siteName);
        self::assertSame($container->get(Clock::class), $greeter->clock);
    }

    public function testSharedServicesReturnTheSameInstance(): void
    {
        $container = $this->load([new ServiceDefinition(Clock::class, Clock::class)]);

        self::assertSame($container->get(Clock::class), $container->get(Clock::class));
    }

    public function testANonSharedServiceReturnsANewInstanceEveryTime(): void
    {
        $container = $this->load([
            new ServiceDefinition(Clock::class, Clock::class, [], null, false),
        ]);

        self::assertNotSame($container->get(Clock::class), $container->get(Clock::class));
    }

    public function testAnAliasResolvesToTheTargetService(): void
    {
        $container = $this->load(
            [new ServiceDefinition(Clock::class, Clock::class)],
            [new AliasDefinition('clock', Clock::class)],
        );

        self::assertTrue($container->has('clock'));
        self::assertSame($container->get(Clock::class), $container->get('clock'));
    }

    public function testAnUnknownIdIsNotPresentAndThrows(): void
    {
        $container = $this->load([new ServiceDefinition(Clock::class, Clock::class)]);

        self::assertFalse($container->has('joos.missing'));

        $this->expectException(NotFoundException::class);
        $container->get('joos.missing');
    }

    public function testAStaticFactoryCreatesTheService(): void
    {
        $container = $this->load([
            new ServiceDefinition(Widget::class, Widget::class, ['static-widget'], [WidgetFactory::class, 'make']),
        ]);

        $widget = $container->get(Widget::class);

        self::assertInstanceOf(Widget::class, $widget);
        self::assertSame('static-widget', $widget->label);
    }

    public function testAnInstanceFactoryCreatesTheService(): void
    {
        $container = $this->load([
            new ServiceDefinition(WidgetFactory::class, WidgetFactory::class),
            new ServiceDefinition(
                Widget::class,
                Widget::class,
                ['instance-widget'],
                [new ServiceReference(WidgetFactory::class), 'create'],
            ),
        ]);

        $widget = $container->get(Widget::class);

        self::assertInstanceOf(Widget::class, $widget);
        self::assertSame('instance-widget', $widget->label);
    }

    public function testAnArrayArgumentMayContainAReference(): void
    {
        $container = $this->load([
            new ServiceDefinition(Clock::class, Clock::class),
            new ServiceDefinition(Bundle::class, Bundle::class, [['first', new ServiceReference(Clock::class)]]),
        ]);

        $bundle = $container->get(Bundle::class);

        self::assertInstanceOf(Bundle::class, $bundle);
        self::assertSame('first', $bundle->items[0]);
        self::assertInstanceOf(Clock::class, $bundle->items[1]);
        self::assertSame($container->get(Clock::class), $bundle->items[1]);
    }

    public function testTheGeneratedSourceReferencesPsrContainerAndNotSymfony(): void
    {
        $source = (new ContainerCompiler())->compile(
            [new ServiceDefinition(Clock::class, Clock::class)],
            [],
            self::NAMESPACE,
            'ContainerSource',
        );

        self::assertStringContainsString('implements ContainerInterface', $source);
        self::assertStringContainsString('use Psr\\Container\\ContainerInterface;', $source);
        self::assertStringNotContainsString('Symfony', $source);
    }

    public function testCompilingTheSameInputTwiceYieldsIdenticalSource(): void
    {
        $compiler = new ContainerCompiler();
        $services = [new ServiceDefinition(Clock::class, Clock::class)];

        self::assertSame(
            $compiler->compile($services, [], self::NAMESPACE, 'ContainerStable'),
            $compiler->compile($services, [], self::NAMESPACE, 'ContainerStable'),
        );
    }

    public function testAnEmptyContainerStillImplementsPsr11(): void
    {
        $container = $this->load([]);

        self::assertInstanceOf(ContainerInterface::class, $container);
        self::assertFalse($container->has('anything'));
    }

    /**
     * @param list<ServiceDefinition> $services
     * @param list<AliasDefinition> $aliases
     */
    private function load(array $services, array $aliases = []): ContainerInterface
    {
        self::$counter++;
        $class = 'Container' . self::$counter;

        $source = (new ContainerCompiler())->compile($services, $aliases, self::NAMESPACE, $class);
        $file = $this->dir . '/' . $class . '.php';
        file_put_contents($file, $source);
        require_once $file;

        $fqcn = self::NAMESPACE . '\\' . $class;

        $container = new $fqcn();

        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
