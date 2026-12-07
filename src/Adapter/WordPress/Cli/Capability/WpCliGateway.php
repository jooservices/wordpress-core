<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Cli\Capability;

/**
 * Calls WP-CLI only when that call can be made.
 *
 * WP-CLI is not a dependency of this package. A normal request never has the class,
 * and the call is skipped rather than fataling.
 */
final class WpCliGateway
{
    /**
     * Whether WP-CLI is running and can take a command.
     */
    public static function available(): bool
    {
        return is_callable(['WP_CLI', 'add_command']);
    }

    public static function call(string $method, mixed ...$arguments): void
    {
        $callable = ['WP_CLI', $method];

        if (!is_callable($callable)) {
            return;
        }

        $callable(...$arguments);
    }
}
