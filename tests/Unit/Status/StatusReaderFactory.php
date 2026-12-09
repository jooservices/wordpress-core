<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Status;

use JOOservices\Core\Kernel\Compat\VersionGuard;
use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\Migration\MigrationRegistry;
use JOOservices\Core\Persistence\Migration\MigrationRunner;
use JOOservices\Core\Persistence\Migration\PendingMigrationReporter;
use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use JOOservices\Core\Status\ContainerState;
use JOOservices\Core\Status\StatusReader;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;

/**
 * A status reader for a test that only cares about one of its parts.
 *
 * The doctor command reads this reader now, so its tests need one; building it in each
 * of them would copy five constructor arguments into three files.
 */
final class StatusReaderFactory
{
    public static function of(
        MigrationRunner $runner,
        MigrationRegistry $registry,
        Database $database,
        bool $compiled = true,
    ): StatusReader {
        return new StatusReader(
            '0.1.0',
            new VersionGuard(80300, '8.3.0', '7.1.5'),
            new PendingMigrationReporter($runner, $registry),
            new ModuleStateRepository($database, new ArrayCache()),
            self::container($compiled),
        );
    }

    /**
     * A reader built around one database, for a test that has nothing but that.
     */
    public static function around(Database $database, MigrationRegistry $registry): StatusReader
    {
        return self::of(new MigrationRunner($database, new SchemaVersionStore($database)), $registry, $database);
    }

    public static function container(bool $compiled): ContainerState
    {
        return new class ($compiled) implements ContainerState {
            public function __construct(private readonly bool $compiled)
            {
            }

            public function isCompiled(): bool
            {
                return $this->compiled;
            }
        };
    }
}
