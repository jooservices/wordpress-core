<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Admin;

use JOOservices\Core\Adapter\WordPress\Cli\WpCliRegistrar;
use JOOservices\Core\Adapter\WordPress\Rest\CapabilityRestRegistrar;
use JOOservices\Core\Kernel\KernelBootRegistrar;
use Psr\Container\ContainerInterface;

/**
 * Connects the kernel boot contract to the WordPress-specific registrations.
 */
final class WordPressKernelRegistrar implements KernelBootRegistrar
{
    public function register(bool $containerCompiled, ContainerInterface $container): void
    {
        global $wpdb;

        if (!$wpdb instanceof \wpdb) {
            return;
        }

        PendingMigrationNotice::registerOnSite();
        ContainerNotCompiledNotice::registerOnSite($containerCompiled);
        WpCliRegistrar::register();
        CapabilityRestRegistrar::register($container);
    }
}
