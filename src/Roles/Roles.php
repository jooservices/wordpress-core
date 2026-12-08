<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

/**
 * The roles of the site and the users who hold them.
 *
 * It is a port so that Core can decide what a role operation means (a taken slug is a
 * conflict, a role with holders cannot just vanish) without a WordPress symbol: the
 * adapter answers only what the site stores and does what it is told.
 */
interface Roles
{
    /**
     * The role with this slug, or null when the site has none.
     */
    public function find(string $slug): ?Role;

    /**
     * Defines a new role, or answers null when the slug is already taken so the caller
     * can refuse rather than overwrite a role someone else relies on.
     *
     * @param array<string, bool> $capabilities
     */
    public function create(string $slug, string $name, array $capabilities): ?Role;

    /**
     * Changes a role and answers it as stored, or null when the site has no such role.
     * A null name or capability map leaves that part alone; a given map is the whole
     * set, so a capability it leaves out is removed.
     *
     * @param array<string, bool>|null $capabilities
     */
    public function update(string $slug, ?string $name, ?array $capabilities): ?Role;

    /**
     * Removes the role definition. The users who held it are not touched here.
     */
    public function delete(string $slug): void;

    /**
     * The ids of the users who currently hold the role.
     *
     * @return list<int>
     */
    public function holders(string $slug): array;

    /**
     * Moves the users from one role to another, keeping any other role they hold, and
     * answers how many were moved.
     *
     * @param list<int> $users
     */
    public function reassign(array $users, string $from, string $to): int;
}
