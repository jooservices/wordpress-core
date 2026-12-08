<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Admin;

use JOOservices\Core\Adapter\WordPress\Cli\WpCliRegistrar;
use JOOservices\Core\Adapter\WordPress\Rest\CapabilityRestRegistrar;
use JOOservices\Core\Adapter\WordPress\Retention\RetentionSchedule;
use JOOservices\Core\Adapter\WordPress\Abilities\AbilityDefinition;
use JOOservices\Core\Adapter\WordPress\Abilities\WordPressAbilities;
use JOOservices\Core\Adapter\WordPress\Cli\Capability\CapabilityCliRegistrar;
use JOOservices\Core\Adapter\WordPress\Module\WordPressModuleBoot;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Registry\CoreCapabilities;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Identity\PolicyAuthority;
use JOOservices\Core\Meta\CoreMetaKeys;
use JOOservices\Core\Meta\MetaKeyRegistrar;
use JOOservices\Core\Meta\MetaKeySchemas;
use LogicException;
use JOOservices\Core\Kernel\KernelBootRegistrar;
use Psr\Container\ContainerInterface;

/**
 * Connects the kernel boot contract to the WordPress-specific registrations.
 */
final class WordPressKernelRegistrar implements KernelBootRegistrar
{
    /**
     * The services are injected rather than resolved here. The container declares their
     * types in CoreServiceGraph, so there is nothing to check at this end: a resolution
     * with a guard would be a branch no installation can take.
     */
    public function __construct(
        private readonly CapabilityRegistry $registry,
        private readonly SchemaLoader $schemas,
        private readonly CapabilityDispatcher $dispatcher,
        private readonly PolicyAuthority $authority,
    ) {
    }

    public function register(bool $containerCompiled, ContainerInterface $container): void
    {
        global $wpdb;

        if (!$wpdb instanceof \wpdb) {
            return;
        }

        // The capabilities are registered before any module boots, because a module
        // that throws must not stop Core answering, and before any surface is wired,
        // because each surface generates itself from what the registry holds then.
        CoreCapabilities::registerInto($this->registry, $container);
        $this->registerCoreMetaKeys($container);
        (new WordPressModuleBoot())->boot($container);

        PendingMigrationNotice::registerOnSite();
        FailedModuleNotice::registerOnSite();
        FailedModuleSiteHealth::registerOnSite();
        ContainerNotCompiledNotice::registerOnSite($containerCompiled);
        WpCliRegistrar::register();
        RetentionSchedule::register();
        CapabilityRestRegistrar::register($container);
        CapabilityCliRegistrar::register($this->registry->contracts(), $this->schemas, $this->dispatcher);

        // listen() hooks nothing and reports false on a WordPress with no Abilities API,
        // which is not an error: there is then no surface to expose.
        (new WordPressAbilities(
            fn (): array => $this->registry->contracts(),
            new AbilityDefinition($this->schemas),
            $this->authority,
            $this->dispatcher,
        ))->listen();
    }

    /**
     * Registers Core's own declared meta keys, so they are validated and appear as
     * registered in meta.list even when no module is installed. They are filled into the
     * shared schema registry and handed to the platform registrar together.
     */
    private function registerCoreMetaKeys(ContainerInterface $container): void
    {
        $metaKeys = $container->get(MetaKeySchemas::class);
        $registrar = $container->get(MetaKeyRegistrar::class);

        if (!$metaKeys instanceof MetaKeySchemas || !$registrar instanceof MetaKeyRegistrar) {
            return;
        }

        foreach (CoreMetaKeys::declared() as $declaration) {
            $metaKeys->register($declaration);
            $registrar->register($declaration);
        }
    }
}
