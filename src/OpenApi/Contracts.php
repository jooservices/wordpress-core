<?php

declare(strict_types=1);

namespace JOOservices\Core\OpenApi;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use ReflectionProperty;

/**
 * Reads the contracts a registry holds, in a stable order.
 *
 * The registry stores its contracts behind a private array and exposes only
 * keyed lookup, so this class enumerates it by reflection. It sorts the result
 * by the versioned key so that two runs over the same registry produce the same
 * order, which is what makes the generated contract byte-identical.
 */
final class Contracts
{
    /**
     * @return list<CapabilityContract>
     */
    public static function fromRegistry(CapabilityRegistry $registry): array
    {
        $property = new ReflectionProperty(CapabilityRegistry::class, 'contracts');

        /** @var array<string, CapabilityContract> $contracts */
        $contracts = $property->getValue($registry);

        $sorted = array_values($contracts);
        usort(
            $sorted,
            static fn (CapabilityContract $left, CapabilityContract $right): int =>
                strcmp($left->key->toString(), $right->key->toString()),
        );

        return $sorted;
    }
}
