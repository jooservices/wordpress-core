<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cli\Capability;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Schema\SchemaLoader;

/**
 * Registers wp joos core <name>@vN for every capability that asks to be exposed.
 *
 * The commands are added only when WP-CLI can be called, which is the same shape
 * WpCliRegistrar uses for migrate and doctor. Capabilities that do not set wpCli
 * are skipped. The registry does not list its contracts, so the caller passes them.
 */
final class CapabilityCliRegistrar
{
    /**
     * @param iterable<CapabilityContract> $contracts
     */
    public static function register(
        iterable $contracts,
        SchemaLoader $schemas,
        CapabilityDispatcher $dispatcher,
    ): void {
        // Nothing to add without WP-CLI, and the work below is not free: building a
        // command's flags reads its input schema from disk, for every exposed
        // capability, on every request. Doing that in a web request spends the time for
        // commands nobody can run, and a schema that cannot be read throws out of the
        // kernel's boot, which takes the whole site down instead of losing a command.
        if (!WpCliGateway::available()) {
            return;
        }

        foreach ($contracts as $contract) {
            if (!$contract->exposure->wpCli) {
                continue;
            }

            $flags = InputFlagMap::fromSchema($schemas->load($contract->inputSchema->fileName));
            $command = new CapabilityCommand($contract->key, $dispatcher, $flags);

            WpCliGateway::call(
                'add_command',
                'joos core ' . $contract->key->toString(),
                $command,
                ['synopsis' => $flags->synopsis()],
            );
        }
    }
}
