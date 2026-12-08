<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Module;

use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Meta\MetaKeyRegistrar;
use JOOservices\Core\Meta\MetaKeySchemas;
use JOOservices\Core\Module\ActiveModuleSet;
use JOOservices\Core\Module\CoreVersion;
use JOOservices\Core\Module\ModuleBootOrder;
use JOOservices\Core\Module\RegistrationOrder;
use JOOservices\Core\Adapter\WordPress\Schedule\WordPressCronSchedules;
use JOOservices\Core\Module\SafeModuleBoot;
use JOOservices\Core\Schedule\DeclaredIntervals;
use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\Migration\CoreTables;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Collects the modules plugins registered and boots them without letting one
 * failure stop Core. The order is whatever ModuleBootOrder supplies, which is
 * registration order until another implementation is in the container.
 */
final class WordPressModuleBoot
{
    /**
     * Boot every module the site registered. Collecting them runs plugin code, so a
     * throw there stays here and Core's own boot continues.
     */
    public function boot(ContainerInterface $container): void
    {
        try {
            $this->bootCollected($container);
        } catch (Throwable) {
            // Collecting modules runs plugin code. A throw there is a broken extension,
            // and Core's own boot has to continue without the modules it did not collect.
        }
    }

    private function bootCollected(ContainerInterface $container): void
    {
        $database = $container->get(Database::class);

        if (!$database instanceof Database) {
            return;
        }

        // Migrations are not applied during boot. With no table there is nowhere to
        // record a failure, and querying it would be the failure that takes the site down.
        if (!$database->tableExists($database->table(CoreTables::MODULE_STATE))) {
            return;
        }

        $states = $container->get(ModuleStateRepository::class);
        $capabilities = $container->get(CapabilityRegistry::class);
        $metaKeys = $container->has(MetaKeySchemas::class) ? $container->get(MetaKeySchemas::class) : null;
        $metaRegistrar = $container->has(MetaKeyRegistrar::class)
            ? $container->get(MetaKeyRegistrar::class)
            : null;
        $values = $container->has(SchemaValidator::class) ? $container->get(SchemaValidator::class) : null;

        if (!$states instanceof ModuleStateRepository || !$capabilities instanceof CapabilityRegistry) {
            return;
        }

        // The catalog already fired the hook, once, so the hash and the boot see
        // the same modules. Collecting here is the path a boot takes when nothing
        // collected ahead of it.
        $registry = ActiveModuleSet::registry() ?? (new WordPressModuleHook())->collect();
        // A host whose container does not declare the registry still boots: the site
        // then offers no module interval, which is what it had before this existed.
        $declared = $container->has(DeclaredIntervals::class) ? $container->get(DeclaredIntervals::class) : null;
        $intervals = $declared instanceof DeclaredIntervals ? $declared : null;
        $boot = new SafeModuleBoot(
            $states,
            $capabilities,
            CoreVersion::fromPluginHeader($this->pluginFile()),
            $metaKeys instanceof MetaKeySchemas ? $metaKeys : null,
            $metaRegistrar instanceof MetaKeyRegistrar ? $metaRegistrar : null,
            $values instanceof SchemaValidator ? $values : null,
            $intervals,
        );
        $boot->boot($this->order($container)->order($registry));
        // WordPress asks for its schedules long after the modules have booted, so the
        // filter is added here, once, and answers from what they declared. With no
        // registry there is nothing to answer with and the filter stays off.
        (new WordPressCronSchedules($intervals))->listen();
    }

    /**
     * The only place the boot order is chosen. An implementation in the container
     * replaces registration order; anything else leaves the registered order as it is.
     */
    private function order(ContainerInterface $container): ModuleBootOrder
    {
        if (!$container->has(ModuleBootOrder::class)) {
            return new RegistrationOrder();
        }

        $order = $container->get(ModuleBootOrder::class);

        return $order instanceof ModuleBootOrder ? $order : new RegistrationOrder();
    }

    private function pluginFile(): string
    {
        return dirname(__DIR__, 4) . '/jooservices-core.php';
    }
}
