<?php

declare(strict_types=1);

namespace JOOservices\Core\Settings;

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
 * The settings operations Core ships.
 */
final class SettingsCapabilities implements CapabilityProvider
{
    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        return [
            new CapabilityContract(
                CapabilityKey::fromString('settings.get@v1'),
                new CapabilityHandlerReference(SettingsGetHandler::class),
                new SchemaReference('schemas/settings/get-input.json'),
                new SchemaReference('schemas/settings/get-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
            ),
            new CapabilityContract(
                CapabilityKey::fromString('settings.set@v1'),
                new CapabilityHandlerReference(SettingsSetHandler::class),
                new SchemaReference('schemas/settings/set-input.json'),
                new SchemaReference('schemas/settings/set-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
            ),
            new CapabilityContract(
                CapabilityKey::fromString('settings.list@v1'),
                new CapabilityHandlerReference(SettingsListHandler::class),
                new SchemaReference('schemas/settings/list-input.json'),
                new SchemaReference('schemas/settings/list-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::PURE,
                TransactionMode::NONE,
                IdempotencyRule::IDEMPOTENT,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
                pagination: new Pagination(defaultSize: 20, maximumSize: 100),
            ),
            new CapabilityContract(
                CapabilityKey::fromString('settings.delete@v1'),
                new CapabilityHandlerReference(SettingsDeleteHandler::class),
                new SchemaReference('schemas/settings/delete-input.json'),
                new SchemaReference('schemas/settings/delete-output.json'),
                new PolicyRequirement('manage_options'),
                SideEffectClass::LOCAL_WRITE,
                TransactionMode::NONE,
                // A second removal finds nothing to remove, so it is not a second success.
                IdempotencyRule::NONE,
                new ExposureFlags(true, new AbilityExposure(true, true), true),
            ),
        ];
    }
}
