<?php

declare(strict_types=1);

namespace JOOservices\Core\Transients;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Registry\CapabilityProvider;

/**
 * The transient operations Core ships: one read, one write that carries a lifetime,
 * and one removal.
 */
final class TransientCapabilities implements CapabilityProvider
{
    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        return [
            new CapabilityContract(
                CapabilityKey::fromString('transient.get@v1'),
                new CapabilityHandlerReference(TransientGetHandler::class),
                new SchemaReference('schemas/transients/get-input.json'),
                new SchemaReference('schemas/transients/get-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
            ),
            new CapabilityContract(
                CapabilityKey::fromString('transient.set@v1'),
                new CapabilityHandlerReference(TransientSetHandler::class),
                new SchemaReference('schemas/transients/set-input.json'),
                new SchemaReference('schemas/transients/set-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
            ),
            new CapabilityContract(
                CapabilityKey::fromString('transient.delete@v1'),
                new CapabilityHandlerReference(TransientDeleteHandler::class),
                new SchemaReference('schemas/transients/delete-input.json'),
                new SchemaReference('schemas/transients/delete-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                // Removing a transient that is already gone is the same success as
                // removing one that was there, so a second removal is a second success.
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
            ),
        ];
    }
}
