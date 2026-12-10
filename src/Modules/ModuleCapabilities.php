<?php

declare(strict_types=1);

namespace JOOservices\Core\Modules;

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
use JOOservices\Core\Capability\Pagination\Pagination;
use JOOservices\Core\Capability\Registry\CapabilityProvider;

/**
 * The module operations Core ships.
 *
 * The policy is activate_plugins, which is what WordPress itself requires to read the
 * plugins screen: the state of what is installed is the same kind of fact.
 */
final class ModuleCapabilities implements CapabilityProvider
{
    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        return [
            new CapabilityContract(
                CapabilityKey::fromString('module.list@v1'),
                new CapabilityHandlerReference(ModuleListHandler::class),
                new SchemaReference('schemas/modules/list-input.json'),
                new SchemaReference('schemas/modules/list-output.json'),
                new PolicyRequirement('activate_plugins'),
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
                pagination: new Pagination(defaultSize: 20, maximumSize: 100),
            ),
        ];
    }
}
