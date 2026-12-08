<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Migration;

use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Persistence\Migration\CoreTables;
use JOOservices\Core\Persistence\Migration\CreateCoreTables;
use JOOservices\Core\Persistence\Migration\Migration;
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

    public function testTheCoreMigrationsAreListedInOrderWithStableIds(): void
    {
        $migrations = CoreMigrations::all();

        // The ids are what a site records as applied, so the first one keeps its id for
        // ever: a changed id would re-run on every installation that already has it, and
        // a changed definition under the same id would reach a fresh install alone.
        self::assertInstanceOf(CreateCoreTables::class, $migrations[0]);
        self::assertSame('2026120401_create_core_tables', $migrations[0]->id());
        self::assertSame(
            ['2026120401_create_core_tables', '2026120801_module_state_message'],
            array_map(static fn (Migration $migration): string => $migration->id(), $migrations),
        );
        self::assertSame('core', CoreMigrations::OWNER);
    }
}
