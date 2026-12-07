<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Registry;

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
use JOOservices\Core\Settings\SettingsGetHandler;
use Psr\Container\ContainerInterface;

/**
 * The capabilities Core itself ships.
 *
 * One declaration serves both readers: contracts/registry.php hands these to the
 * OpenAPI generator and the drift and parity gates at build time, and the kernel
 * registers the same list at boot. A second list would be a second truth, and the
 * gates exist precisely to catch a contract that is described but not registered.
 */
final class CoreCapabilities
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
        ];
    }

    /**
     * Registers every Core capability, so a caller that has the handler container does
     * not have to know which contracts exist.
     */
    public static function registerInto(CapabilityRegistry $registry, ContainerInterface $handlers): void
    {
        foreach (self::contracts() as $contract) {
            $registry->register($contract, $handlers);
        }
    }
}
