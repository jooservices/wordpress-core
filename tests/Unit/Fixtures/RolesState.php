<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Fixtures;

/**
 * The roles and role holders the stand-in WordPress role functions answer from.
 */
final class RolesState
{
    /** @var array<string, array{name: string, capabilities: array<string, bool>}> roles by slug */
    public static array $roles = [];

    /** @var array<int, list<string>> the role slugs each user holds, by user id */
    public static array $members = [];

    /**
     * The capabilities each user holds in their own right, as WordPress keeps them on
     * the user beside the role names, by user id.
     *
     * @var array<int, array<string, bool>>
     */
    public static array $ownCapabilities = [];

    public static ?\WP_Roles $wpRoles = null;
}
