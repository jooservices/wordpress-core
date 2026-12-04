<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

/**
 * The content hash of the active module set and their versions.
 *
 * The build writes build/container-<hash>.php, and the kernel computes the same
 * hash at runtime to find the file, so the algorithm is part of Core's contract,
 * not an implementation detail of the build tool. It covers the set only: the
 * order the modules are declared in does not change it.
 */
final class ContainerHash
{
    private const LENGTH = 16;

    /**
     * @param list<array{name: string, version: string}> $modules
     */
    public static function compute(array $modules): string
    {
        $sorted = $modules;
        usort(
            $sorted,
            static fn (array $a, array $b): int => [$a['name'], $a['version']] <=> [$b['name'], $b['version']],
        );

        $canonical = '';

        foreach ($sorted as $module) {
            $canonical .= $module['name'] . '@' . $module['version'] . "\n";
        }

        return substr(hash('sha256', $canonical), 0, self::LENGTH);
    }
}
