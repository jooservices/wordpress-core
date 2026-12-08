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
 *
 * Reading the cron is not enough for an integration that has to change it, and
 * WordPress has no route for that, so scheduling, unscheduling and rescheduling are
 * capabilities too. Each one asks for manage_options, the same policy as the read:
 * changing when code runs is not a lesser privilege than seeing it.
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
            new CapabilityContract(
                CapabilityKey::fromString('schedule.create@v1'),
                new CapabilityHandlerReference(ScheduleCreateHandler::class),
                new SchemaReference('schemas/schedule/create-input.json'),
                new SchemaReference('schemas/schedule/create-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                IdempotencyRule::NONE,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
            ),
            new CapabilityContract(
                CapabilityKey::fromString('schedule.update@v1'),
                new CapabilityHandlerReference(ScheduleUpdateHandler::class),
                new SchemaReference('schemas/schedule/update-input.json'),
                new SchemaReference('schemas/schedule/update-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
            ),
            new CapabilityContract(
                CapabilityKey::fromString('schedule.delete@v1'),
                new CapabilityHandlerReference(ScheduleDeleteHandler::class),
                new SchemaReference('schemas/schedule/delete-input.json'),
                new SchemaReference('schemas/schedule/delete-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                IdempotencyRule::NONE,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
            ),
        ];
    }
}
