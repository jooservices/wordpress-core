<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cli;

use JOOservices\Core\Cli\ContainerWarmCommand;
use JOOservices\Core\Module\ActiveModuleSet;

/**
 * Builds container:warm against the modules the catalog collected for this request.
 */
final class SiteContainer
{
    /**
     * The package root, and the modules the catalog remembered for this request.
     */
    public static function warm(): ContainerWarmCommand
    {
        return new ContainerWarmCommand(
            dirname(__DIR__, 4),
            ActiveModuleSet::identities(),
            ActiveModuleSet::services(),
        );
    }
}
