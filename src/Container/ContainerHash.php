<?php

declare(strict_types=1);

namespace JOOservices\Core\Container;

/**
 * The content hash of the build manifest and the modules active on a site.
 *
 * The build writes build/container-<hash>.php, and the kernel computes the same
 * hash at runtime to find the file, so the algorithm is part of Core's contract,
 * not an implementation detail of the build tool. Order does not change it.
 * The manifest stays as it was, and each active module's key and version is
 * added after it, so a site with a module and a site without it do not share
 * an artifact. With no active module the hash is the manifest alone, which is
 * what the build tool computes.
 */
final class ContainerHash
{
    private const LENGTH = 16;

    /**
     * @param list<array{name: string, version: string}> $modules
     * @param list<array{key: string, version: string}> $active
     */
    public static function compute(array $modules, array $active = []): string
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

        $activeSorted = $active;
        usort(
            $activeSorted,
            static fn (array $a, array $b): int => [$a['key'], $a['version']] <=> [$b['key'], $b['version']],
        );

        if ($activeSorted !== []) {
            // A line with no "@" cannot be a manifest entry or a module, so the
            // two sections cannot cancel each other out.
            $canonical .= "#\n";

            foreach ($activeSorted as $module) {
                $canonical .= $module['key'] . '@' . $module['version'] . "\n";
            }
        }

        return substr(hash('sha256', $canonical), 0, self::LENGTH);
    }
}
