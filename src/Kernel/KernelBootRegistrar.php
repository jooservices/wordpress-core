<?php

declare(strict_types=1);

namespace JOOservices\Core\Kernel;

use Psr\Container\ContainerInterface;

/**
 * Registers the runtime integrations supplied by the host platform.
 *
 * The container is passed in because some of those integrations resolve services from
 * it, the REST routes among them. The kernel must not name an adapter, so what an
 * adapter needs travels through this contract rather than through an import.
 */
interface KernelBootRegistrar
{
    public function register(bool $containerCompiled, ContainerInterface $container): void;
}
