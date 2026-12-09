<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use JOOservices\Core\Meta\CoreMetaKeys;
use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Persistence\Migration\CoreTables;

/**
 * Capabilities, tables, meta keys and cron intervals already claimed, and the owner of each.
 *
 * Core's tables come from CoreTables::all() and its meta keys from CoreMetaKeys, both owned
 * by Core. A module is recorded only after its manifest has been accepted.
 */
final readonly class ClaimLedger
{
    /**
     * @param array<string, string> $capabilities
     * @param array<string, string> $tables
     * @param array<string, string> $meta keyed by object type and key
     * @param array<string, string> $schedules
     */
    private function __construct(
        private array $capabilities,
        private array $tables,
        private array $meta,
        private array $schedules = [],
    ) {
    }

    public static function core(): self
    {
        $tables = [];

        foreach (CoreTables::all() as $table) {
            $tables[$table] = CoreMigrations::OWNER;
        }

        $meta = [];

        foreach (CoreMetaKeys::declared() as $declaration) {
            $meta[self::metaKey($declaration->objectType, $declaration->key)] = CoreMigrations::OWNER;
        }

        return new self([], $tables, $meta);
    }

    public function capabilityOwner(string $key): ?string
    {
        return $this->capabilities[$key] ?? null;
    }

    public function tableOwner(string $table): ?string
    {
        return $this->tables[$table] ?? null;
    }

    public function metaOwner(string $objectType, string $key): ?string
    {
        return $this->meta[self::metaKey($objectType, $key)] ?? null;
    }

    /**
     * Who declared this cron interval, or null when nobody has. Two modules declaring
     * one name is the same collision as two modules claiming one table: whichever
     * length the second asks for, only one can be what the scheduler waits.
     */
    public function scheduleOwner(string $name): ?string
    {
        return $this->schedules[$name] ?? null;
    }

    public function withModule(ModuleManifest $module): self
    {
        $capabilities = $this->capabilities;
        $tables = $this->tables;
        $meta = $this->meta;
        $schedules = $this->schedules;

        foreach ($module->capabilities as $capability) {
            $capabilities[$capability] = $module->key;
        }

        foreach ($module->tables as $table) {
            $tables[$table] = $module->key;
        }

        foreach ($module->meta as $declaration) {
            $meta[self::metaKey($declaration->objectType, $declaration->key)] = $module->key;
        }

        foreach ($module->schedules as $schedule) {
            $schedules[$schedule->name] = $module->key;
        }

        return new self($capabilities, $tables, $meta, $schedules);
    }

    private static function metaKey(string $objectType, string $key): string
    {
        return $objectType . "\0" . $key;
    }
}
