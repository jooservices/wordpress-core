<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container;

use JOOservices\Core\Container\ContainerHash;
use JOOservices\Core\Container\ContainerLoader;
use JOOservices\Core\Container\CoreServiceGraph;
use JOOservices\Core\Container\ModuleServices;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Kernel\KernelBootRegistrar;
use JOOservices\Core\Tests\Unit\Container\Fixtures\Clock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Http\Problem\ProblemRenderer;

final class ContainerLoaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/joos-container-loader-' . bin2hex(random_bytes(6));
        mkdir($this->root);
        mkdir($this->root . '/build');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/build/*.php') ?: [] as $file) {
            unlink($file);
        }

        if (is_file($this->root . '/probe.php')) {
            unlink($this->root . '/probe.php');
        }

        rmdir($this->root . '/build');
        if (is_file($this->root . '/joos-modules.json')) {
            unlink($this->root . '/joos-modules.json');
        }
        rmdir($this->root);
    }

    public function testItBuildsTheRuntimeGraphWhenTheCompiledArtifactIsMissing(): void
    {
        $this->writeManifest();

        $loaded = (new ContainerLoader($this->root))->load();

        self::assertFalse($loaded->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $loaded->container);
        $registry = $loaded->container->get(CapabilityRegistry::class);
        $renderer = $loaded->container->get(ProblemRenderer::class);
        self::assertInstanceOf(CapabilityRegistry::class, $registry);
        self::assertInstanceOf(ProblemRenderer::class, $renderer);
        self::assertSame(CapabilityRegistry::class, $registry::class);
        self::assertSame(ProblemRenderer::class, $renderer::class);
    }

    public function testItLoadsTheCompiledArtifactWhenPresent(): void
    {
        $this->writeManifest();
        $this->writeCompiledContainer();

        $loaded = (new ContainerLoader($this->root))->load();

        self::assertTrue($loaded->compiled);
        self::assertInstanceOf(ContainerInterface::class, $loaded->container);
        $registry = $loaded->container->get(CapabilityRegistry::class);
        $renderer = $loaded->container->get(ProblemRenderer::class);
        self::assertInstanceOf(CapabilityRegistry::class, $registry);
        self::assertInstanceOf(ProblemRenderer::class, $renderer);
        self::assertSame(CapabilityRegistry::class, $registry::class);
        self::assertSame(ProblemRenderer::class, $renderer::class);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testItFallsBackWhenACompiledArtifactHasAnOutdatedServiceGraph(): void
    {
        $this->writeManifest();
        $hash = ContainerHash::compute([['name' => 'core', 'version' => '0.1.0']]);
        $graph = CoreServiceGraph::definitions();
        $services = array_values(array_filter(
            $graph['services'],
            static fn (ServiceDefinition $service): bool => $service->id !== KernelBootRegistrar::class,
        ));
        $source = (new \JOOservices\Core\Container\ContainerCompiler())->compile(
            $services,
            $graph['aliases'],
        );
        file_put_contents($this->root . '/build/container-' . $hash . '.php', $source);

        $loaded = (new ContainerLoader($this->root))->load();

        self::assertFalse($loaded->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $loaded->container);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testItRejectsACompiledContainerWithoutItsServiceMap(): void
    {
        $this->writeManifest();
        $hash = ContainerHash::compute([['name' => 'core', 'version' => '0.1.0']]);
        file_put_contents(
            $this->root . '/build/container-' . $hash . '.php',
            <<<'PHP'
            <?php

            namespace JOOservices\Core\Container\Generated;

            final class Container implements \Psr\Container\ContainerInterface
            {
                public function get(string $id): mixed
                {
                    return new \stdClass();
                }

                public function has(string $id): bool
                {
                    return true;
                }
            }
            PHP,
        );

        $loaded = (new ContainerLoader($this->root))->load();

        self::assertFalse($loaded->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $loaded->container);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testItRejectsACompiledContainerWithoutItsAliasMap(): void
    {
        $this->writeManifest();
        $hash = ContainerHash::compute([['name' => 'core', 'version' => '0.1.0']]);
        file_put_contents(
            $this->root . '/build/container-' . $hash . '.php',
            <<<'PHP'
            <?php

            namespace JOOservices\Core\Container\Generated;

            final class Container implements \Psr\Container\ContainerInterface
            {
                private const METHOD_MAP = [];

                public function get(string $id): mixed
                {
                    return new \stdClass();
                }

                public function has(string $id): bool
                {
                    return true;
                }
            }
            PHP,
        );

        $loaded = (new ContainerLoader($this->root))->load();

        self::assertFalse($loaded->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $loaded->container);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedServiceMaps(): iterable
    {
        yield 'service map is not an array' => ["'invalid'", '[]'];
        yield 'alias map is not an array' => ['[]', "'invalid'"];
    }

    #[DataProvider('malformedServiceMaps')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testItRejectsCompiledMapsThatAreNotArrays(string $services, string $aliases): void
    {
        $this->writeManifest();
        $hash = ContainerHash::compute([['name' => 'core', 'version' => '0.1.0']]);
        $source = "<?php\n"
            . "namespace JOOservices\\Core\\Container\\Generated;\n"
            . "final class Container implements \\Psr\\Container\\ContainerInterface\n"
            . "{\n"
            . '    private const METHOD_MAP = ' . $services . ";\n"
            . '    private const ALIASES = ' . $aliases . ";\n"
            . "    public function get(string \$id): mixed { return new \\stdClass(); }\n"
            . "    public function has(string \$id): bool { return true; }\n"
            . "}\n";
        file_put_contents($this->root . '/build/container-' . $hash . '.php', $source);

        $loaded = (new ContainerLoader($this->root))->load();

        self::assertFalse($loaded->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $loaded->container);
    }

    public function testItFallsBackWhenTheExpectedArtifactCannotBeLoaded(): void
    {
        $this->writeManifest();
        $hash = ContainerHash::compute([['name' => 'core', 'version' => '0.1.0']]);
        $artifact = $this->root . '/build/container-' . $hash . '.php';

        file_put_contents($artifact, "<?php\nreturn;\n");
        $missingClass = (new ContainerLoader($this->root))->load();
        self::assertFalse($missingClass->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $missingClass->container);

        file_put_contents($artifact, "<?php\nif (\n");
        $invalidPhp = (new ContainerLoader($this->root))->load();
        self::assertFalse($invalidPhp->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $invalidPhp->container);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testItRejectsACompiledClassThatDoesNotImplementTheContainerPort(): void
    {
        $this->writeManifest();
        $hash = ContainerHash::compute([['name' => 'core', 'version' => '0.1.0']]);
        file_put_contents(
            $this->root . '/build/container-' . $hash . '.php',
            "<?php\nnamespace JOOservices\\Core\\Container\\Generated;\nfinal class Container {}\n",
        );

        $loaded = (new ContainerLoader($this->root))->load();

        self::assertFalse($loaded->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $loaded->container);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testItFallsBackWhenTheCompiledArtifactThrowsWhileLoading(): void
    {
        $this->writeManifest();
        $hash = ContainerHash::compute([['name' => 'core', 'version' => '0.1.0']]);
        file_put_contents(
            $this->root . '/build/container-' . $hash . '.php',
            "<?php\nthrow new RuntimeException('unusable artifact');\n",
        );

        $loaded = (new ContainerLoader($this->root))->load();

        self::assertFalse($loaded->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $loaded->container);
    }

    public function testItIgnoresAnArtifactForAStaleModuleHash(): void
    {
        $this->writeManifest();
        $oldHash = ContainerHash::compute([['name' => 'core', 'version' => '0.0.9']]);
        file_put_contents($this->root . '/build/container-' . $oldHash . '.php', '<?php');

        $loaded = (new ContainerLoader($this->root))->load();

        self::assertFalse($loaded->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $loaded->container);
        self::assertTrue($loaded->container->has(CapabilityRegistry::class));
    }

    public function testItFallsBackWhenTheModuleManifestCannotBeRead(): void
    {
        $loaded = (new ContainerLoader($this->root))->load();

        self::assertFalse($loaded->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $loaded->container);
    }

    public function testItFallsBackForMalformedModuleManifests(): void
    {
        $manifests = [
            '{',
            'null',
            '{}',
            '{"modules":"invalid"}',
            '{"modules":[]}',
            '{"modules":[null]}',
            '{"modules":[{"name":false,"version":"1"}]}',
            '{"modules":[{"name":"core","version":" "}]}',
        ];

        foreach ($manifests as $manifest) {
            file_put_contents($this->root . '/joos-modules.json', $manifest);

            $loaded = (new ContainerLoader($this->root))->load();

            self::assertFalse($loaded->compiled, $manifest);
            self::assertInstanceOf(RuntimeContainer::class, $loaded->container, $manifest);
            self::assertTrue($loaded->container->has(CapabilityRegistry::class), $manifest);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAnActiveModuleMakesThePreviousArtifactUnusable(): void
    {
        // The artifact is the one the build writes: the manifest, and no module service.
        // Passing an active module with no extra service is what makes this fail when the
        // hash ignores the active set, because the old file's graph would then still match.
        $this->writeManifest();
        $this->writeCompiledContainer();

        $loaded = (new ContainerLoader($this->root))->load([
            ['key' => 'sample', 'version' => '1.4.0'],
        ]);

        self::assertFalse($loaded->compiled);
        self::assertInstanceOf(RuntimeContainer::class, $loaded->container);
        self::assertTrue($loaded->container->has(CapabilityRegistry::class));
    }

    public function testTheFallbackResolvesAModuleServiceAndKeepsACoreService(): void
    {
        $this->writeManifest();

        $loaded = (new ContainerLoader($this->root))->load(
            [['key' => 'sample', 'version' => '1.4.0']],
            [
                new ServiceDefinition(CapabilityRegistry::class, Clock::class),
                new ServiceDefinition(Clock::class, Clock::class),
                new ServiceDefinition(Clock::class, Clock::class),
            ],
        );

        self::assertFalse($loaded->compiled);
        $registry = $loaded->container->get(CapabilityRegistry::class);
        self::assertInstanceOf(CapabilityRegistry::class, $registry);
        $clock = $loaded->container->get(Clock::class);
        self::assertInstanceOf(Clock::class, $clock);
        self::assertSame('fixture-clock', $clock->now());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testItLoadsAnArtifactThatCarriesTheActiveModuleService(): void
    {
        $this->writeManifest();
        $active = [['key' => 'sample', 'version' => '1.4.0']];
        $service = new ServiceDefinition(Clock::class, Clock::class);
        $modules = [['name' => 'core', 'version' => '0.1.0']];
        $hash = ContainerHash::compute($modules, $active);
        $graph = CoreServiceGraph::definitions();
        $source = (new \JOOservices\Core\Container\ContainerCompiler())->compile(
            array_merge($graph['services'], ModuleServices::accepted([$service])),
            $graph['aliases'],
        );
        file_put_contents($this->root . '/build/container-' . $hash . '.php', $source);

        $loaded = (new ContainerLoader($this->root))->load($active, [$service]);

        self::assertTrue($loaded->compiled);
        $clock = $loaded->container->get(Clock::class);
        self::assertInstanceOf(Clock::class, $clock);
        self::assertSame('fixture-clock', $clock->now());
    }

    private function writeManifest(): void
    {
        file_put_contents(
            $this->root . '/joos-modules.json',
            json_encode(['modules' => [['name' => 'core', 'version' => '0.1.0']]], JSON_THROW_ON_ERROR),
        );
    }

    private function writeCompiledContainer(): void
    {
        $modules = [['name' => 'core', 'version' => '0.1.0']];
        $hash = ContainerHash::compute($modules);
        $graph = CoreServiceGraph::definitions();
        $source = (new \JOOservices\Core\Container\ContainerCompiler())->compile(
            $graph['services'],
            $graph['aliases'],
        );
        file_put_contents($this->root . '/build/container-' . $hash . '.php', $source);
    }
}
