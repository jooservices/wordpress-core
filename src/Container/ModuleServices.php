<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

/**
 * Decides which services a module may add to the graph.
 *
 * A module that reuses a Core id, or repeats an id, would replace the service
 * the rest of the graph was built against. Those definitions are left out, so
 * the compiled file and the fallback keep Core's own services.
 */
final class ModuleServices
{
    /**
     * Core's own ids stay, and a repeated module id is kept once, so a module
     * cannot replace a service the rest of the graph was built against.
     *
     * @param list<ServiceDefinition> $moduleServices
     * @return list<ServiceDefinition>
     */
    public static function accepted(array $moduleServices): array
    {
        $owned = [];

        foreach (CoreServiceGraph::definitions()['services'] as $service) {
            $owned[$service->id] = true;
        }

        $accepted = [];

        foreach ($moduleServices as $service) {
            if (isset($owned[$service->id])) {
                continue;
            }

            $owned[$service->id] = true;
            $accepted[] = $service;
        }

        return $accepted;
    }
}
