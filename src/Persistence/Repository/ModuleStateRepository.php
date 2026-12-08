<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Repository;

use JOOservices\Core\Persistence\Cache\CachePort;
use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\Migration\CoreTables;

/**
 * The one owner of joos_module_state: whether each module is installed, active or
 * failed, at which version, and the message a failed boot left behind. The read by
 * module runs on every boot, so it is cached, and a write drops the entry.
 */
final class ModuleStateRepository
{
    private const GROUP = 'joos_module_state';

    private const SAVE = 'INSERT INTO %i (module, state, version, message, updated_at)'
        . " VALUES (%s, %s, %s, NULLIF(%s, ''), UTC_TIMESTAMP())"
        . ' ON DUPLICATE KEY UPDATE state = VALUES(state), version = VALUES(version),'
        . ' message = VALUES(message), updated_at = VALUES(updated_at)';

    private const FIND = 'SELECT module, state, version, message, updated_at FROM %i WHERE module = %s LIMIT 1';

    private const ALL = 'SELECT module, state, version, message, updated_at FROM %i ORDER BY module';

    private const REMOVE = 'DELETE FROM %i WHERE module = %s';

    public function __construct(private readonly Database $database, private readonly CachePort $cache)
    {
    }

    /**
     * Record a module's state, replacing the one it had.
     * An empty message clears a failure message the row was holding.
     */
    public function save(string $module, string $state, string $version, string $message = ''): void
    {
        $this->database->execute(
            self::SAVE,
            [$this->database->table(CoreTables::MODULE_STATE), $module, $state, $version, $message],
        );
        $this->cache->delete(self::GROUP, $module);
    }

    /**
     * One module's state, served from the cache when it can be.
     *
     * @return array<string, string|null>|null
     */
    public function find(string $module): ?array
    {
        $cached = $this->cache->get(self::GROUP, $module);

        if (is_array($cached)) {
            /** @var array<string, string|null> $cached */
            return $cached;
        }

        $row = $this->database->row(self::FIND, [$this->database->table(CoreTables::MODULE_STATE), $module]);

        if ($row !== null) {
            $this->cache->set(self::GROUP, $module, $row);
        }

        return $row;
    }

    /**
     * Every module's state, read from the table so a listing is never stale.
     *
     * @return list<array<string, string|null>>
     */
    public function all(): array
    {
        return $this->database->rows(self::ALL, [$this->database->table(CoreTables::MODULE_STATE)]);
    }

    /**
     * Forget a module, for one that was uninstalled.
     */
    public function remove(string $module): void
    {
        $this->database->execute(self::REMOVE, [$this->database->table(CoreTables::MODULE_STATE), $module]);
        $this->cache->delete(self::GROUP, $module);
    }
}
