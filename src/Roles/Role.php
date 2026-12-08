<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

/**
 * One role as WordPress stores it: a slug, a display name and a map of capability to
 * whether it is granted.
 *
 * The map keeps the booleans because WordPress does: a capability stored as false is an
 * explicit denial, which is not the same as the role not mentioning it.
 */
final readonly class Role
{
    /**
     * @param array<string, bool> $capabilities
     */
    public function __construct(
        public string $slug,
        public string $name,
        public array $capabilities,
    ) {
    }

    /**
     * The answer a capability gives for this role.
     *
     * An empty map is handed over as an empty object: PHP cannot tell an empty list from
     * an empty map, and a role without capabilities answered as [] would fail the very
     * schema that says capabilities is an object.
     *
     * @return array{slug: string, name: string, capabilities: array<string, bool>|object}
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'capabilities' => $this->capabilities === [] ? (object) [] : $this->capabilities,
        ];
    }
}
