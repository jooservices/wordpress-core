<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Migration;

use JOOservices\Core\Persistence\Migration\MigrationRunner;
use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
use PHPUnit\Framework\TestCase;

final class OwnerSchemaVersionTest extends TestCase
{
    public function testAC1EachOwnerRecordsItsOwnSchemaVersion(): void
    {
        $database = new FakeDatabase();
        $database->tables['wp_joos_schema_versions'] = true;
        $store = new SchemaVersionStore($database);
        $runner = new MigrationRunner($database, $store);
        $coreFirst = new RecordingMigration('001_core');
        $coreSecond = new RecordingMigration('002_core');
        $portfolio = new RecordingMigration('001_portfolio');
        $portfolioSecond = new RecordingMigration('002_portfolio');

        $runner->run('core', [$coreFirst]);

        self::assertSame(['001_core'], $store->applied('core'));
        self::assertSame([], $store->applied('portfolio'));
        self::assertSame(1, $coreFirst->runs);
        self::assertSame(0, $portfolio->runs);

        $runner->run('portfolio', [$portfolioSecond, $portfolio]);

        self::assertSame(['001_core'], $store->applied('core'));
        self::assertSame(['001_portfolio', '002_portfolio'], $store->applied('portfolio'));
        self::assertSame(1, $coreFirst->runs);
        self::assertSame(0, $coreSecond->runs);

        $runner->run('core', [$coreSecond, $coreFirst]);

        self::assertSame(['001_core', '002_core'], $store->applied('core'));
        self::assertSame(['001_portfolio', '002_portfolio'], $store->applied('portfolio'));
        self::assertSame(1, $coreSecond->runs);
        self::assertSame(1, $portfolio->runs);
        self::assertSame(1, $portfolioSecond->runs);
    }
}
