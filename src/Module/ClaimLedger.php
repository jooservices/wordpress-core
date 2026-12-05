<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Persistence\Migration\CoreTables;

/**
 * Capabilities and tables already claimed, and the owner of each.
 *
 * Core's tables come from CoreTables::all() and are owned by Core. A module is
 * recorded only after its manifest has been accepted.
 */
final readonly class ClaimLedger
{
    /**
     * @param array<string, string> $capabilities
     * @param array<string, string> $tables
     */
    private function __construct(
        private array $capabilities,
        private array $tables,
    ) {
    }

    public static function core(): self
    {
        $tables = [];

        foreach (CoreTables::all() as $table) {
            $tables[$table] = CoreMigrations::OWNER;
        }

        return new self([], $tables);
    }

    public function capabilityOwner(string $key): ?string
    {
        return $this->capabilities[$key] ?? null;
    }

    public function tableOwner(string $table): ?string
    {
        return $this->tables[$table] ?? null;
    }

    public function withModule(ModuleManifest $module): self
    {
        $capabilities = $this->capabilities;
        $tables = $this->tables;

        foreach ($module->capabilities as $capability) {
            $capabilities[$capability] = $module->key;
        }

        foreach ($module->tables as $table) {
            $tables[$table] = $module->key;
        }

        return new self($capabilities, $tables);
    }
}
