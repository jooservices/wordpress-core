<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Rest;

use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use LogicException;
use Psr\Container\ContainerInterface;

/** Wires the REST adapter to the same services the capability pipeline and kernel expose. */
final class CapabilityRestRegistrar
{
    public static function register(ContainerInterface $container): void
    {
        global $wpdb;

        if (!$wpdb instanceof \wpdb) {
            return;
        }

        $registry = $container->get(CapabilityRegistry::class);

        if (!$registry instanceof CapabilityRegistry) {
            throw new LogicException(sprintf(
                'The Core container returned an invalid %s for REST exposure.',
                CapabilityRegistry::class,
            ));
        }

        $dispatcher = $container->get(CapabilityDispatcher::class);

        if (!$dispatcher instanceof CapabilityDispatcher) {
            throw new LogicException(sprintf(
                'The Core container returned an invalid %s for REST exposure.',
                CapabilityDispatcher::class,
            ));
        }

        $problems = $container->get(ProblemRenderer::class);

        if (!$problems instanceof ProblemRenderer) {
            throw new LogicException(sprintf(
                'The Core container returned an invalid %s for REST exposure.',
                ProblemRenderer::class,
            ));
        }

        (new RestExposureAdapter(
            static fn (): array => $registry->contracts(),
            $dispatcher,
            $problems,
        ))->listen();
    }
}
