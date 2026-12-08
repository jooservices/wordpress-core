<?php

declare(strict_types=1);

namespace JOOservices\Core\Schedule;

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
 * The scheduled-event operations Core ships.
 */
final class ScheduleCapabilities implements CapabilityProvider
{
    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        return [
            new CapabilityContract(
                CapabilityKey::fromString('schedule.list@v1'),
                new CapabilityHandlerReference(ScheduleListHandler::class),
                new SchemaReference('schemas/schedule/list-input.json'),
                new SchemaReference('schemas/schedule/list-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
                pagination: new Pagination(defaultSize: 50, maximumSize: 200),
            ),
            new CapabilityContract(
                CapabilityKey::fromString('schedule.get@v1'),
                new CapabilityHandlerReference(ScheduleGetHandler::class),
                new SchemaReference('schemas/schedule/get-input.json'),
                new SchemaReference('schemas/schedule/get-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
            ),
        ];
    }
}
