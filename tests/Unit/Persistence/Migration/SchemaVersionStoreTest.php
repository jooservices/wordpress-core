<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Migration;

use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
use PHPUnit\Framework\TestCase;

final class SchemaVersionStoreTest extends TestCase
{
    public function testNothingIsAppliedBeforeTheTableExists(): void
    {
        $store = new SchemaVersionStore(new FakeDatabase());

        self::assertSame([], $store->applied('core'));
    }

    public function testRecordsAreKeptPerOwner(): void
    {
        $database = new FakeDatabase();
        $database->tables['wp_joos_schema_versions'] = true;
        $store = new SchemaVersionStore($database);

        self::assertTrue($store->record('core', '001'));
        self::assertTrue($store->record('portfolio', '001'));
        self::assertSame(['001'], $store->applied('core'));
        self::assertSame(['001'], $store->applied('portfolio'));
        self::assertSame([], $store->applied('other'));
    }

    public function testRecordingTheSameMigrationTwiceWritesOnce(): void
    {
        $database = new FakeDatabase();
        $store = new SchemaVersionStore($database);

        self::assertTrue($store->record('core', '001'));
        self::assertFalse($store->record('core', '001'));
        self::assertSame(['001'], $database->log['core']);
    }
}
