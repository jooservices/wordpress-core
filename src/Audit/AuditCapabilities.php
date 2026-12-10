<?php

declare(strict_types=1);

namespace JOOservices\Core\Audit;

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
 * The audit trail read as an operation.
 *
 * The trail is written on every dispatch, and until this read exists only SQL can answer
 * who changed what. It asks for manage_options like the other administrative reads: a
 * row names the caller, the capability and what was asked, which is not for every user.
 */
final class AuditCapabilities implements CapabilityProvider
{
    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        return [
            new CapabilityContract(
                CapabilityKey::fromString('audit.list@v1'),
                new CapabilityHandlerReference(AuditListHandler::class),
                new SchemaReference('schemas/audit/list-input.json'),
                new SchemaReference('schemas/audit/list-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
                pagination: new Pagination(defaultSize: 20, maximumSize: 100),
            ),
        ];
    }
}
