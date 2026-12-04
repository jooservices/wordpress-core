<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

use InvalidArgumentException;

/**
 * The owners whose migrations can be reported and applied together.
 *
 * Core registers itself. A module registers on the same registry, under its
 * own owner key, when it is installed.
 */
final class MigrationRegistry
{
    /** @var array<string, list<Migration>> */
    private array $sets = [];

    /**
     * The registry Core ships with: Core has registered its own migrations.
     */
    public static function create(): self
    {
        $registry = new self();
        CoreMigrations::register($registry);

        return $registry;
    }

    /**
     * @param list<Migration> $migrations
     */
    public function register(string $owner, array $migrations): void
    {
        if ($owner === '') {
            throw new InvalidArgumentException('An owner key is required.');
        }

        if (isset($this->sets[$owner])) {
            throw new InvalidArgumentException('Owner already registered: ' . $owner);
        }

        $this->sets[$owner] = $migrations;
    }

    /**
     * Owners in the order they registered.
     *
     * @return list<string>
     */
    public function owners(): array
    {
        return array_keys($this->sets);
    }

    /**
     * @return list<Migration>
     */
    public function migrations(string $owner): array
    {
        if (!isset($this->sets[$owner])) {
            throw new InvalidArgumentException('Owner is not registered: ' . $owner);
        }

        return $this->sets[$owner];
    }
}
