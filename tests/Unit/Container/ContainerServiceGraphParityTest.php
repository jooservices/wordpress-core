<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container;

use JOOservices\Core\Container\CoreServiceGraph;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use Opis\JsonSchema\Schema;
use PHPUnit\Framework\TestCase;
use ReflectionObject;
use RuntimeException;

final class ContainerServiceGraphParityTest extends TestCase
{
    private const TOOL = __DIR__ . '/../../../tools/container-compile';

    private string $root;

    public function testCurrentRequestActorResolverKeepsOnlyStringServerKeys(): void
    {
        $original = $_SERVER;

        try {
            $_SERVER = [];
            self::assertSame(
                [],
                $this->serverBag(CoreServiceGraph::currentActorResolver()),
            );
            $_SERVER = ['SERVER_NAME' => 'site.test', 0 => 'numeric key'];
            self::assertSame(
                ['SERVER_NAME' => 'site.test'],
                $this->serverBag(CoreServiceGraph::currentActorResolver()),
            );
        } finally {
            $_SERVER = $original;
        }
    }

    public function testSchemaLoaderFactoryLoadsSchemasBelowTheCoreInstallationRoot(): void
    {
        $loader = CoreServiceGraph::schemaLoader();

        self::assertInstanceOf(SchemaLoader::class, $loader);
        self::assertInstanceOf(Schema::class, $loader->load('tests/Unit/Capability/Schema/fixtures/root.json'));
    }

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/joos-service-graph-' . bin2hex(random_bytes(6));
        mkdir($this->root);
        file_put_contents(
            $this->root . '/joos-modules.json',
            json_encode(['modules' => [['name' => 'core', 'version' => '0.1.0']]], JSON_THROW_ON_ERROR),
        );
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
    }

    public function testTheCompilerAndRuntimeResolveTheSameCompleteGraph(): void
    {
        $build = $this->root . '/build';
        $this->execute([PHP_BINARY, self::TOOL, $this->root . '/joos-modules.json', $build]);
        $files = glob($build . '/container-*.php') ?: [];
        self::assertCount(1, $files);

        $probe = $this->root . '/probe.php';
        file_put_contents(
            $probe,
            "<?php\n"
            . 'require ' . var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true) . ";\n"
            . 'require ' . var_export($files[0], true) . ";\n"
            // The Database service wraps the running site's connection; this process has no
            // WordPress, so the stand-in the adapter tests use takes its place.
            . 'require ' . var_export(dirname(__DIR__) . '/Fixtures/wpdb.php', true) . ";\n"
            . "\$GLOBALS['wpdb'] = new wpdb();\n"
            . <<<'PHP'

            $graphClass = implode(chr(92), ['JOOservices', 'Core', 'Container', 'CoreServiceGraph']);
            $runtimeClass = implode(chr(92), ['JOOservices', 'Core', 'Container', 'RuntimeContainer']);
            $compiledClass = implode(chr(92), ['JOOservices', 'Core', 'Container', 'Generated', 'Container']);
            $graph = $graphClass::definitions();
            $runtime = new $runtimeClass($graph['services'], $graph['aliases']);
            $compiled = new $compiledClass();
            $reflection = new ReflectionClass($compiled);
            $methodMap = $reflection->getConstant('METHOD_MAP');
            $aliasMap = $reflection->getConstant('ALIASES');
            $compiledIds = array_merge(array_keys($methodMap), array_keys($aliasMap));
            $runtimeIds = array_merge(
                array_map(static fn ($service): string => $service->id, $graph['services']),
                array_map(static fn ($alias): string => $alias->id, $graph['aliases']),
            );
            $classes = [];

            foreach ($runtimeIds as $id) {
                $classes[$id] = [
                    $runtime->get($id)::class,
                    $compiled->get($id)::class,
                ];
            }

            $contractClass = implode(chr(92), ['JOOservices', 'Core', 'Capability', 'Contract', 'CapabilityContract']);
            $keyClass = implode(chr(92), ['JOOservices', 'Core', 'Capability', 'Contract', 'CapabilityKey']);
            $schemaClass = implode(chr(92), ['JOOservices', 'Core', 'Capability', 'Contract', 'SchemaReference']);
            $handlerReferenceClass = implode(
                chr(92),
                ['JOOservices', 'Core', 'Capability', 'Contract', 'CapabilityHandlerReference'],
            );
            $policyClass = implode(chr(92), ['JOOservices', 'Core', 'Capability', 'Contract', 'PolicyRequirement']);
            $sideEffectClass = implode(chr(92), ['JOOservices', 'Core', 'Capability', 'Contract', 'SideEffectClass']);
            $transactionClass = implode(chr(92), ['JOOservices', 'Core', 'Capability', 'Contract', 'TransactionMode']);
            $idempotencyClass = implode(chr(92), ['JOOservices', 'Core', 'Capability', 'Contract', 'IdempotencyRule']);
            $exposureClass = implode(chr(92), ['JOOservices', 'Core', 'Capability', 'Contract', 'ExposureFlags']);
            $abilityClass = implode(chr(92), ['JOOservices', 'Core', 'Capability', 'Contract', 'AbilityExposure']);
            $registryClass = implode(chr(92), ['JOOservices', 'Core', 'Capability', 'Registry', 'CapabilityRegistry']);
            $dispatcherClass = implode(
                chr(92),
                ['JOOservices', 'Core', 'Capability', 'Pipeline', 'CapabilityDispatcher'],
            );
            $handlerClass = implode(
                chr(92),
                [
                    'JOOservices', 'Core', 'Tests', 'Unit', 'Capability', 'Pipeline', 'Fixtures',
                    'StaticCapabilityHandler',
                ],
            );
            $runtimeContainerClass = implode(chr(92), ['JOOservices', 'Core', 'Container', 'RuntimeContainer']);
            $serviceDefinitionClass = implode(chr(92), ['JOOservices', 'Core', 'Container', 'ServiceDefinition']);
            $contract = new $contractClass(
                $keyClass::fromString('kernel.probe@v1'),
                new $handlerReferenceClass($handlerClass),
                new $schemaClass('probe/input.json'),
                new $schemaClass('probe/output.json'),
                new $policyClass('probe.read'),
                constant($sideEffectClass . '::PURE'),
                constant($transactionClass . '::NONE'),
                constant($idempotencyClass . '::IDEMPOTENT'),
                new $exposureClass(
                    false,
                    new $abilityClass(false, false),
                    false,
                ),
            );
            $key = $contract->key;
            $runtimeRegistry = $runtime->get($registryClass);
            $compiledRegistry = $compiled->get($registryClass);
            $runtimeDispatcher = $runtime->get($dispatcherClass);
            $compiledDispatcher = $compiled->get($dispatcherClass);
            $handlerContainer = new $runtimeContainerClass([
                new $serviceDefinitionClass($handlerClass, $handlerClass, [[]]),
            ]);
            $runtimeRegistry->register($contract, $handlerContainer);
            $compiledRegistry->register($contract, $handlerContainer);

            echo json_encode([
                'compiledIds' => $compiledIds,
                'runtimeIds' => $runtimeIds,
                'classes' => $classes,
                'runtimeCapability' => $runtimeRegistry->resolve($key)->key->toString(),
                'compiledCapability' => $compiledRegistry->resolve($key)->key->toString(),
                'runtimeDispatcher' => $runtimeDispatcher::class,
                'compiledDispatcher' => $compiledDispatcher::class,
            ], JSON_THROW_ON_ERROR);
            PHP,
        );

        $result = $this->execute([PHP_BINARY, $probe]);
        $decoded = json_decode($result, true, 16, JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new RuntimeException('The graph probe returned invalid JSON data.');
        }

        $compiledIds = $decoded['compiledIds'] ?? null;
        $runtimeIds = $decoded['runtimeIds'] ?? null;
        $classes = $decoded['classes'] ?? null;
        $runtimeCapability = $decoded['runtimeCapability'] ?? null;
        $compiledCapability = $decoded['compiledCapability'] ?? null;
        $runtimeDispatcher = $decoded['runtimeDispatcher'] ?? null;
        $compiledDispatcher = $decoded['compiledDispatcher'] ?? null;

        if (
            !is_array($compiledIds)
            || !is_array($runtimeIds)
            || !is_array($classes)
            || !is_string($runtimeCapability)
            || !is_string($compiledCapability)
            || !is_string($runtimeDispatcher)
            || !is_string($compiledDispatcher)
        ) {
            throw new RuntimeException('The graph probe returned an incomplete result.');
        }

        $graph = CoreServiceGraph::definitions();
        $expectedIds = array_merge(
            array_map(static fn ($service): string => $service->id, $graph['services']),
            array_map(static fn ($alias): string => $alias->id, $graph['aliases']),
        );
        self::assertSame($expectedIds, $compiledIds);
        self::assertSame($expectedIds, $runtimeIds);
        self::assertSame('kernel.probe@v1', $runtimeCapability);
        self::assertSame($runtimeCapability, $compiledCapability);
        self::assertSame('JOOservices\\Core\\Capability\\Pipeline\\CapabilityDispatcher', $runtimeDispatcher);
        self::assertSame($runtimeDispatcher, $compiledDispatcher);

        foreach ($expectedIds as $id) {
            $resolved = $classes[$id] ?? null;

            if (!is_array($resolved)) {
                throw new RuntimeException('The graph probe omitted ' . $id . '.');
            }

            self::assertCount(2, $resolved, $id);
            self::assertSame($resolved[0], $resolved[1], $id);
        }

        foreach ($graph['services'] as $service) {
            $resolved = $classes[$service->id] ?? null;

            if (!is_array($resolved) || !is_string($resolved[0] ?? null)) {
                throw new RuntimeException('The graph probe returned no class for ' . $service->id . '.');
            }

            self::assertSame($service->class, $resolved[0], $service->id);
        }
    }

    /**
     * @param list<string> $command
     */
    private function execute(array $command): string
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Could not start the container graph probe.');
        }

        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        if ($status !== 0) {
            throw new RuntimeException($output);
        }

        return $output;
    }

    private function remove(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $name) {
            $child = $path . '/' . $name;

            if (is_dir($child)) {
                $this->remove($child);
            } else {
                unlink($child);
            }
        }

        rmdir($path);
    }

    private function serverBag(object $resolver): mixed
    {
        $property = (new ReflectionObject($resolver))->getProperty('server');

        return $property->getValue($resolver);
    }
}
