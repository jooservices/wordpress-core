<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Registry;

use JOOservices\Core\Audit\AuditCapabilities;
use JOOservices\Core\Cache\CacheCapabilities;
use JOOservices\Core\Tokens\TokenCapabilities;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Meta\MetaCapabilities;
use JOOservices\Core\Modules\ModuleCapabilities;
use JOOservices\Core\Registry\RegistryCapabilities;
use JOOservices\Core\Roles\RolesCapabilities;
use JOOservices\Core\Schedule\ScheduleCapabilities;
use JOOservices\Core\Settings\SettingsCapabilities;
use JOOservices\Core\Status\StatusCapabilities;
use JOOservices\Core\Transients\TransientCapabilities;
use Psr\Container\ContainerInterface;

/**
 * The capabilities Core itself ships, gathered from the areas that declare them.
 *
 * One declaration serves both readers: contracts/registry.php hands these to the
 * OpenAPI generator and the drift and parity gates at build time, and the kernel
 * registers the same list at boot. A second list would be a second truth, and the
 * gates exist precisely to catch a contract that is described but not registered.
 *
 * An area adds itself here in one line and keeps its own contracts in its own file,
 * so two areas growing at once do not grow into each other.
 */
final class CoreCapabilities
{
    /**
     * Every area of Core that ships capabilities.
     *
     * @var list<class-string<CapabilityProvider>>
     */
    private const PROVIDERS = [
        SettingsCapabilities::class,
        RolesCapabilities::class,
        MetaCapabilities::class,
        ScheduleCapabilities::class,
        TransientCapabilities::class,
        CacheCapabilities::class,
        TokenCapabilities::class,
        ModuleCapabilities::class,
        StatusCapabilities::class,
        RegistryCapabilities::class,
        AuditCapabilities::class,
    ];

    /**
     * @return list<CapabilityContract>
     */
    public static function contracts(): array
    {
        $contracts = [];

        foreach (self::PROVIDERS as $provider) {
            foreach ($provider::contracts() as $contract) {
                $contracts[] = $contract;
            }
        }

        return $contracts;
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
