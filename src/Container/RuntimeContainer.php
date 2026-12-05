<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

use Psr\Container\ContainerInterface;
use ReflectionClass;

/**
 * Builds the Core graph in memory when the compiled artifact is unavailable.
 */
final class RuntimeContainer implements ContainerInterface
{
    /** @var array<string, ServiceDefinition> */
    private array $definitions = [];

    /** @var array<string, string> */
    private array $aliases = [];

    /** @var array<string, object> */
    private array $services = [];

    /**
     * @param list<ServiceDefinition> $definitions
     * @param list<AliasDefinition> $aliases
     */
    public function __construct(array $definitions, array $aliases = [])
    {
        foreach ($definitions as $definition) {
            $this->definitions[$definition->id] = $definition;
        }

        foreach ($aliases as $alias) {
            $this->aliases[$alias->id] = $alias->target;
        }
    }

    public function get(string $id): mixed
    {
        if (isset($this->aliases[$id])) {
            return $this->get($this->aliases[$id]);
        }

        if (!isset($this->definitions[$id])) {
            throw NotFoundException::for($id);
        }

        if (isset($this->services[$id])) {
            return $this->services[$id];
        }

        $service = $this->create($this->definitions[$id]);

        if (!$this->definitions[$id]->shared) {
            return $service;
        }

        return $this->services[$id] = $service;
    }

    public function has(string $id): bool
    {
        return isset($this->definitions[$id]) || isset($this->aliases[$id]);
    }

    private function create(ServiceDefinition $definition): object
    {
        $arguments = array_map(fn (mixed $argument): mixed => $this->resolve($argument), $definition->arguments);

        if ($definition->factory === null) {
            if (!class_exists($definition->class)) {
                throw new \UnexpectedValueException('A service definition class must be loadable.');
            }

            return (new ReflectionClass($definition->class))->newInstanceArgs($arguments);
        }

        [$target, $method] = $definition->factory;
        $factory = $target instanceof ServiceReference ? $this->get($target->id) : $target;

        if (!is_callable([$factory, $method])) {
            throw new \UnexpectedValueException('A service factory must be callable.');
        }

        $service = call_user_func_array([$factory, $method], $arguments);

        if (!is_object($service)) {
            throw new \UnexpectedValueException('A container factory must return an object.');
        }

        return $service;
    }

    private function resolve(mixed $value): mixed
    {
        if ($value instanceof ServiceReference) {
            return $this->get($value->id);
        }

        if (!is_array($value)) {
            return $value;
        }

        $resolved = [];

        foreach ($value as $key => $item) {
            $resolved[$key] = $this->resolve($item);
        }

        return $resolved;
    }
}
