<?php

declare(strict_types=1);

namespace JOOservices\Core\Kernel;

use LogicException;
use Psr\Container\ContainerInterface;

/**
 * Checks that the selected service graph contains its required boot adapter.
 */
final class KernelBootRegistrarResolver
{
    public function resolve(ContainerInterface $container): KernelBootRegistrar
    {
        $registrar = $container->get(KernelBootRegistrar::class);

        if (!$registrar instanceof KernelBootRegistrar) {
            throw new LogicException('The service graph has no valid kernel boot registrar.');
        }

        return $registrar;
    }
}
