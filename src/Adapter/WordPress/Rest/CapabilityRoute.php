<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Rest;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;

/**
 * Maps the immutable capability key and effect declaration to a REST route and method.
 */
final class CapabilityRoute
{
    public static function path(CapabilityKey $key): string
    {
        return '/capabilities/' . str_replace('.', '/', $key->name) . '/v' . $key->version;
    }

    public static function method(CapabilityContract $contract): string
    {
        if ($contract->sideEffectClass === SideEffectClass::PURE) {
            return 'GET';
        }

        if (
            ($contract->sideEffectClass === SideEffectClass::EXTERNAL
                || $contract->sideEffectClass === SideEffectClass::MIXED)
            && $contract->idempotencyRule === IdempotencyRule::IDEMPOTENT
        ) {
            return 'DELETE';
        }

        return 'POST';
    }
}
