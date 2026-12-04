<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Migration;

use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Persistence\Migration\CoreTables;
use JOOservices\Core\Persistence\Migration\CreateCoreTables;
use PHPUnit\Framework\TestCase;

final class CreateCoreTablesTest extends TestCase
{
    public function testItCreatesTheSixTablesWithTheSitePrefixAndCharset(): void
    {
        $database = new FakeDatabase();
        $database->prefix = 'site_';

        (new CreateCoreTables())->up($database);

        self::assertCount(6, $database->schemas);

        foreach (CoreTables::all() as $index => $logical) {
            $sql = $database->schemas[$index];

            self::assertStringStartsWith('CREATE TABLE site_' . $logical . " (\n", $sql);
            self::assertStringContainsString(
                ') ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;',
                $sql,
            );
            self::assertStringContainsString('PRIMARY KEY  (', $sql);
        }
    }

    public function testNoForeignKeyIsDeclared(): void
    {
        $database = new FakeDatabase();

        (new CreateCoreTables())->up($database);

        foreach ($database->schemas as $sql) {
            self::assertStringNotContainsStringIgnoringCase('FOREIGN KEY', $sql);
            self::assertStringNotContainsStringIgnoringCase('REFERENCES', $sql);
        }
    }

    public function testTheJobsTableCarriesTheClaimIndexAndEveryClaimColumn(): void
    {
        $database = new FakeDatabase();

        (new CreateCoreTables())->up($database);

        $jobs = $database->schemas[0];

        self::assertStringContainsString('KEY claim (status,run_after,lease_until)', $jobs);

        foreach (
            [
                'id', 'kind', 'payload', 'status', 'attempts', 'run_after', 'lease_owner',
                'lease_until', 'idempotency_key', 'last_error', 'created_at', 'updated_at',
            ] as $column
        ) {
            self::assertMatchesRegularExpression('/^' . $column . ' /m', $jobs, $column);
        }
    }

    public function testTheTableNameIsResolvedOnEveryCallNotCached(): void
    {
        $migration = new CreateCoreTables();
        $database = new FakeDatabase();

        $migration->up($database);
        $database->prefix = 'wp_2_';
        $migration->up($database);

        self::assertStringStartsWith('CREATE TABLE wp_joos_jobs ', $database->schemas[0]);
        self::assertStringStartsWith('CREATE TABLE wp_2_joos_jobs ', $database->schemas[6]);
    }

    public function testTheMigrationIsTheOnlyCoreMigrationAndHasAStableId(): void
    {
        $migrations = CoreMigrations::all();

        self::assertCount(1, $migrations);
        self::assertInstanceOf(CreateCoreTables::class, $migrations[0]);
        self::assertSame('2026120401_create_core_tables', $migrations[0]->id());
        self::assertSame('core', CoreMigrations::OWNER);
    }
}
