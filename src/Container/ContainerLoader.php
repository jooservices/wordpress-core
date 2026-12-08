<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

use Psr\Container\ContainerInterface;
use ReflectionClass;
use Throwable;

/**
 * Loads the artifact for the active module hash or builds the graph in memory.
 */
final class ContainerLoader
{
    private const COMPILED_CLASS = 'JOOservices\\Core\\Container\\Generated\\Container';

    public function __construct(private readonly string $root)
    {
    }

    /**
     * The artifact is used only when its hash is the manifest plus these modules.
     * Anything else is the in-memory graph, with the same module services added,
     * so a site whose artifact is for a different module set still resolves what
     * the active modules added. The loader never asks WordPress; the kernel passes
     * the modules the catalog collected.
     *
     * @param list<array{key: string, version: string}> $active
     * @param list<ServiceDefinition> $moduleServices
     */
    public function load(array $active = [], array $moduleServices = []): ContainerLoadResult
    {
        $accepted = ModuleServices::accepted($moduleServices);
        $modules = DeclaredModules::read($this->root . '/joos-modules.json');

        if ($modules !== null) {
            $hash = ContainerHash::compute($modules, $active);
            $file = $this->root . '/build/container-' . $hash . '.php';

            if (is_file($file)) {
                $compiled = $this->compiled($file, $accepted);

                if ($compiled !== null) {
                    return $compiled;
                }
            }
        }

        $graph = CoreServiceGraph::definitions();

        return new ContainerLoadResult(
            new RuntimeContainer(array_merge($graph['services'], $accepted), $graph['aliases']),
            false,
        );
    }

    /**
     * @param list<ServiceDefinition> $moduleServices
     */
    private function compiled(string $file, array $moduleServices): ?ContainerLoadResult
    {
        try {
            require_once $file;
            $class = $this->compiledClass();

            if (!is_a($class, ContainerInterface::class, true)) {
                return null;
            }

            $path = realpath($file);
            $reflection = new ReflectionClass($class);

            if (
                !is_string($path)
                || $reflection->getFileName() !== $path
                || !$this->hasCurrentServiceGraph($reflection, $moduleServices)
            ) {
                return null;
            }

            return new ContainerLoadResult(new $class(), true);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @param list<ServiceDefinition> $moduleServices
     */
    private function hasCurrentServiceGraph(ReflectionClass $reflection, array $moduleServices): bool
    {
        if (!$reflection->hasConstant('METHOD_MAP') || !$reflection->hasConstant('ALIASES')) {
            return false;
        }

        $services = $reflection->getConstant('METHOD_MAP');
        $aliases = $reflection->getConstant('ALIASES');

        if (!is_array($services)) {
            return false;
        }

        if (!is_array($aliases)) {
            return false;
        }

        $compiledIds = array_merge(array_keys($services), array_keys($aliases));
        $graph = CoreServiceGraph::definitions();
        $expectedIds = array_merge(
            array_map(static fn (ServiceDefinition $service): string => $service->id, $graph['services']),
            array_map(static fn (AliasDefinition $alias): string => $alias->id, $graph['aliases']),
            array_map(static fn (ServiceDefinition $service): string => $service->id, $moduleServices),
        );
        sort($compiledIds);
        sort($expectedIds);

        return $compiledIds === $expectedIds;
    }

    private function compiledClass(): string
    {
        return self::COMPILED_CLASS;
    }
}
