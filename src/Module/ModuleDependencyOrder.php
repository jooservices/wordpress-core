<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

/**
 * Derives the boot order from what manifests declare, because order assumed from
 * registration would boot a module before the module it needs. It never throws for a bad
 * graph: a missing dependency or a cycle refuses the modules it touches and leaves the rest
 * to boot. The result depends only on the manifests and their order, so two requests over the
 * same registrations boot the same way; registration order breaks every tie.
 */
final class ModuleDependencyOrder
{
    /**
     * @param list<ModuleManifest> $manifests in registration order
     */
    public function plan(array $manifests): ModuleBootPlan
    {
        $declared = [];

        foreach ($manifests as $manifest) {
            $declared[$manifest->key] = $manifest->modules;
        }

        $order = $this->order($declared);
        $placed = array_flip($order);
        $refusals = $this->refuse($declared, $placed);

        return new ModuleBootPlan($order, $refusals);
    }

    /**
     * Places, one at a time, the first module in registration order whose dependencies are all
     * placed. A module that never becomes ready is left out for refuse() to explain.
     *
     * @param array<string, list<string>> $declared
     * @return list<string>
     */
    private function order(array $declared): array
    {
        $order = [];
        $placed = [];

        do {
            $progressed = false;

            foreach ($declared as $key => $dependencies) {
                if (isset($placed[$key]) || !$this->allPlaced($dependencies, $placed)) {
                    continue;
                }

                $placed[$key] = true;
                $order[] = (string) $key;
                $progressed = true;

                break;
            }
        } while ($progressed);

        return $order;
    }

    /**
     * @param list<string> $dependencies
     * @param array<string, mixed> $placed
     */
    private function allPlaced(array $dependencies, array $placed): bool
    {
        foreach ($dependencies as $dependency) {
            if (!isset($placed[$dependency])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Explains every module order() left out: an absent dependency first, then membership of a
     * cycle, and otherwise that a dependency it needs was itself refused.
     *
     * @param array<string, list<string>> $declared
     * @param array<string, int> $placed
     * @return list<ModuleRefusal>
     */
    private function refuse(array $declared, array $placed): array
    {
        $left = array_diff_key($declared, $placed);
        $reasons = [];

        foreach ($left as $key => $dependencies) {
            $absent = array_values(array_filter(
                $dependencies,
                static fn(string $dependency): bool => !isset($declared[$dependency]),
            ));

            if ($absent !== []) {
                $reasons[$key] = ModuleRefusal::missing((string) $key, $absent);
            }
        }

        foreach (array_keys($left) as $key) {
            if (isset($reasons[$key])) {
                continue;
            }

            $path = $this->cycleThrough((string) $key, $left);

            if ($path === null) {
                continue;
            }

            foreach ($path as $member) {
                $reasons[$member] ??= ModuleRefusal::cycle($member, $path);
            }
        }

        $refusals = [];

        foreach ($left as $key => $dependencies) {
            $blocker = (string) array_key_first(array_intersect_key(array_flip($dependencies), $left));
            $refusals[] = $reasons[$key] ?? ModuleRefusal::unavailable((string) $key, $blocker);
        }

        return $refusals;
    }

    /**
     * The shortest way from a module back to itself through modules that did not boot, or null
     * when it is not in a cycle. Dependencies are followed in the order they are declared, so the
     * path named in the refusal is the same on every request.
     *
     * @param array<string, list<string>> $left
     * @return list<string>|null
     */
    private function cycleThrough(string $start, array $left): ?array
    {
        $queue = [[$start]];
        $seen = [];

        while ($queue !== []) {
            $path = array_shift($queue);

            foreach ($left[$path[count($path) - 1]] as $dependency) {
                if ($dependency === $start) {
                    return [...$path, $start];
                }

                if (isset($left[$dependency]) && !isset($seen[$dependency])) {
                    $seen[$dependency] = true;
                    $queue[] = [...$path, $dependency];
                }
            }
        }

        return null;
    }
}
