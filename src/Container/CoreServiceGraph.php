<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use JOOservices\Core\Kernel\KernelBootRegistrar;

/**
 * The service definitions used by both the build compiler and runtime fallback.
 */
final class CoreServiceGraph
{
    /**
     * @return array{services: list<ServiceDefinition>, aliases: list<AliasDefinition>}
     */
    public static function definitions(): array
    {
        return [
            'services' => [
                new ServiceDefinition(CapabilityRegistry::class, CapabilityRegistry::class),
                new ServiceDefinition(ProblemRenderer::class, ProblemRenderer::class),
                new ServiceDefinition(
                    KernelBootRegistrar::class,
                    'JOOservices\\Core\\Adapter\\WordPress\\Admin\\WordPressKernelRegistrar',
                ),
            ],
            'aliases' => [],
        ];
    }
}
