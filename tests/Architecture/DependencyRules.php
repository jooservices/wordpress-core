<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Architecture;

/**
 * The dependency direction of the Core layers (Architecture and Infrastructure,
 * section 2). A layer is the first namespace segment under JOOservices\Core.
 *
 * - Domain depends on nothing of ours.
 * - Port depends on Domain only.
 * - Application depends on Port, Domain and Capability only.
 * - Nothing outside Adapter depends on Adapter.
 *
 * Layers not listed in ALLOWED (Capability, Middleware, Policy, Persistence, Kernel)
 * may depend on any layer except Adapter. A layer always may use itself.
 */
final class DependencyRules
{
    public const ADAPTER = 'Adapter';

    /** @var array<string, list<string>> */
    public const ALLOWED = [
        'Domain' => [],
        'Port' => ['Domain'],
        'Application' => ['Port', 'Domain', 'Capability'],
    ];

    /**
     * @param array<string, string> $sources file label => PHP source
     * @return list<string> one line per violation, naming file, line and the class
     */
    public static function violations(array $sources): array
    {
        $violations = [];

        foreach ($sources as $label => $source) {
            $scan = DependencyScanner::scan($source);
            $layer = self::layer($scan['namespace']);

            if ($layer === null || $layer === self::ADAPTER) {
                continue;
            }

            foreach ($scan['references'] as $reference) {
                $target = self::layer($reference['name']);

                if ($target === null || $target === $layer || self::permitted($layer, $target)) {
                    continue;
                }

                $violations[] = sprintf(
                    '%s:%d %s must not depend on %s (%s)',
                    $label,
                    $reference['line'],
                    $layer,
                    $target,
                    $reference['name'],
                );
            }
        }

        return $violations;
    }

    private static function permitted(string $layer, string $target): bool
    {
        if (isset(self::ALLOWED[$layer])) {
            return in_array($target, self::ALLOWED[$layer], true);
        }

        return $target !== self::ADAPTER;
    }

    private static function layer(string $name): ?string
    {
        $root = rtrim(DependencyScanner::ROOT, '\\');

        if (!str_starts_with($name, $root . '\\')) {
            return null;
        }

        $segments = explode('\\', substr($name, strlen($root) + 1));

        return $segments[0];
    }
}
