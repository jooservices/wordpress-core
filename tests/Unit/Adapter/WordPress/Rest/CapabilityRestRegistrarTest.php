<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Rest;

use JOOservices\Core\Adapter\WordPress\Rest\CapabilityRestRegistrar;
use JOOservices\Core\Adapter\WordPress\Rest\RestExposureAdapter;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\IdentityFixtures;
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

    public function testItHooksTheAdapterUsingTheRegistrysServices(): void
    {
        $registry = new CapabilityRegistry();
        $registry->register(IdentityFixtures::contract('manage_options'), IdentityFixtures::handlerContainer());

        CapabilityRestRegistrar::register($this->container($this->services($registry)));

        self::assertSame(['rest_api_init'], array_column(RestProbe::$actions, 0));
        self::assertSame([], RestProbe::$routes);

        RestProbe::$currentAction = 'rest_api_init';
        RestProbe::$actions[0][1]();

        self::assertSame(['/capabilities/profile/get/v1'], $this->registeredRoutes());
    }

    public function testASiteWithoutAWordPressDatabaseHooksNothingAndReadsNoService(): void
    {
        unset($GLOBALS['wpdb']);

        CapabilityRestRegistrar::register($this->container([]));

        self::assertSame([], RestProbe::$actions);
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
        $services = $this->services();
        $services[$invalidService] = new \stdClass();
        $adapterContainer = $this->container($services);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($invalidService);

        CapabilityRestRegistrar::register($adapterContainer);
    }

    /**
     * @return list<string>
     */
    private function registeredRoutes(): array
    {
        return array_keys(RestProbe::$routes[RestExposureAdapter::NAMESPACE] ?? []);
    }

    /**
     * @return array<class-string, object>
     */
    private function services(?CapabilityRegistry $registry = null): array
    {
        $registry ??= new CapabilityRegistry();

        return [
            CapabilityRegistry::class => $registry,
            CapabilityDispatcher::class => StubbedDispatcher::over($registry),
            ProblemRenderer::class => new ProblemRenderer(),
        ];
    }

    /**
     * @param array<string, mixed> $services
     */
    private function container(array $services): ContainerInterface
    {
        return new class ($services) implements ContainerInterface {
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
    }
}
