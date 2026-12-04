<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

use JsonException;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use Throwable;

/**
 * Loads the artifact for the active module hash or builds Core's graph in memory.
 */
final class ContainerLoader
{
    private const COMPILED_CLASS = 'JOOservices\\Core\\Container\\Generated\\Container';

    public function __construct(private readonly string $root)
    {
    }

    public function load(): ContainerLoadResult
    {
        $modules = $this->modules();

        if ($modules !== null) {
            $hash = ContainerHash::compute($modules);
            $file = $this->root . '/build/container-' . $hash . '.php';

            if (is_file($file)) {
                $compiled = $this->compiled($file);

                if ($compiled !== null) {
                    return $compiled;
                }
            }
        }

        $graph = CoreServiceGraph::definitions();

        return new ContainerLoadResult(
            new RuntimeContainer($graph['services'], $graph['aliases']),
            false,
        );
    }

    /**
     * @return list<array{name: string, version: string}>|null
     */
    private function modules(): ?array
    {
        $path = $this->root . '/joos-modules.json';
        $json = is_file($path) ? file_get_contents($path) : false;

        if ($json === false) {
            return null;
        }

        try {
            $declared = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($declared) || !is_array($declared['modules'] ?? null)) {
            return null;
        }

        $entries = array_values($declared['modules']);

        if ($entries === []) {
            return null;
        }

        $modules = [];

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                return null;
            }

            $name = $entry['name'] ?? null;
            $version = $entry['version'] ?? null;

            if (!is_string($name) || trim($name) === '' || !is_string($version) || trim($version) === '') {
                return null;
            }

            $modules[] = ['name' => $name, 'version' => $version];
        }

        return $modules;
    }

    private function compiled(string $file): ?ContainerLoadResult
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
                || !$this->hasCurrentServiceGraph($reflection)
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
     */
    private function hasCurrentServiceGraph(ReflectionClass $reflection): bool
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
