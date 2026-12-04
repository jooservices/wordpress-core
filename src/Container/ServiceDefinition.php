<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

/**
 * One service the compiler writes into the compiled container.
 */
final readonly class ServiceDefinition
{
    /**
     * @param list<ServiceReference|array<mixed>|string|int|float|bool|null> $arguments
     * @param array{0: string|ServiceReference, 1: string}|null $factory
     */
    public function __construct(
        public string $id,
        public string $class,
        public array $arguments = [],
        public ?array $factory = null,
        public bool $shared = true,
    ) {
    }
}
