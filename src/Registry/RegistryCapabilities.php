<?php

declare(strict_types=1);

namespace JOOservices\Core\Registry;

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
 * The registry read as an operation of its own: what this installation can do.
 *
 * It is the one capability whose subject is the others, which is what lets a screen or
 * a generic runner be built from the contract instead of from a copy of it. Reading the
 * registry is still a privileged act, because the list says which operations exist and
 * what each one needs, so it asks for manage_options like every other administrative
 * read.
 */
final class RegistryCapabilities implements CapabilityProvider
{
    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        return [
            new CapabilityContract(
                CapabilityKey::fromString('capability.list@v1'),
                new CapabilityHandlerReference(CapabilityListHandler::class),
                new SchemaReference('schemas/capability/list-input.json'),
                new SchemaReference('schemas/capability/list-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
                // The schemas make an entry large, so a page is smaller than a listing
                // of keys would be: twenty of these is already a long answer.
                pagination: new Pagination(defaultSize: 20, maximumSize: 50),
            ),
        ];
    }
}
