<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Rest;

use JOOservices\Core\Adapter\WordPress\Rest\CapabilityRestRegistrar;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Container\CoreServiceGraph;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use JOOservices\Core\Tests\Unit\Fixtures\RestProbe;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CapabilityRestRegistrarTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/RestProbe.php';
        require_once __DIR__ . '/../../../Fixtures/wpdb.php';
        $GLOBALS['wpdb'] = new \wpdb();
        RestProbe::reset();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb']);
    }

    public function testItHooksTheAdapterUsingTheCoreServiceGraph(): void
    {
        $definitions = CoreServiceGraph::definitions();
        $container = new RuntimeContainer($definitions['services'], $definitions['aliases']);

        CapabilityRestRegistrar::register($container);

        self::assertSame(['rest_api_init'], array_column(RestProbe::$actions, 0));
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function invalidServices(): array
    {
        return [
            'registry' => [CapabilityRegistry::class],
            'dispatcher' => [CapabilityDispatcher::class],
            'problem renderer' => [ProblemRenderer::class],
        ];
    }

    #[DataProvider('invalidServices')]
    public function testAnInvalidCoreServiceIsRefused(string $invalidService): void
    {
        $definitions = CoreServiceGraph::definitions();
        $container = new RuntimeContainer($definitions['services'], $definitions['aliases']);
        $services = [
            CapabilityRegistry::class => $container->get(CapabilityRegistry::class),
            CapabilityDispatcher::class => $container->get(CapabilityDispatcher::class),
            ProblemRenderer::class => $container->get(ProblemRenderer::class),
        ];
        $services[$invalidService] = new \stdClass();
        $adapterContainer = new class ($services) implements ContainerInterface {
            /** @param array<string, mixed> $services */
            public function __construct(private readonly array $services)
            {
            }

            public function get(string $id): mixed
            {
                return $this->services[$id];
            }

            public function has(string $id): bool
            {
                return isset($this->services[$id]);
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($invalidService);

        CapabilityRestRegistrar::register($adapterContainer);
    }
}
