<?php

declare(strict_types=1);

/**
 * Stand-ins for the WordPress hook, user and error symbols the Abilities adapter touches.
 * The real behaviour is proved in the Integration suite.
 */

use JOOservices\Core\Tests\Unit\Fixtures\AbilitiesProbe;

require_once __DIR__ . '/WpError.php';

function add_action(string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1): bool
{
    AbilitiesProbe::$actions[] = [$hook_name, $callback, $priority, $accepted_args];

    return true;
}

function doing_action(?string $hook_name = null): bool
{
    return $hook_name === AbilitiesProbe::$currentAction;
}

function get_current_user_id(): int
{
    return AbilitiesProbe::$userId;
}

function rest_get_authenticated_app_password(): ?string
{
    return AbilitiesProbe::$applicationPassword;
}
