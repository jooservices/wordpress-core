<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Migration;

use InvalidArgumentException;
use JOOservices\Core\Persistence\Migration\MigrationRunner;
use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
use PHPUnit\Framework\TestCase;

final class MigrationRunnerTest extends TestCase
{
    private FakeDatabase $database;

    private MigrationRunner $runner;

    protected function setUp(): void
    {
        $this->database = new FakeDatabase();
        $this->database->tables['wp_joos_schema_versions'] = true;
        $this->runner = new MigrationRunner($this->database, new SchemaVersionStore($this->database));
    }

    public function testRunAppliesPendingMigrationsInIdOrderAndRecordsEach(): void
    {
        $second = new RecordingMigration('002_second');
        $first = new RecordingMigration('001_first');

        $ran = $this->runner->run('core', [$second, $first]);

        self::assertSame(['001_first', '002_second'], $ran);
        self::assertSame(['001_first', '002_second'], $this->database->log['core']);
        self::assertSame(1, $first->runs);
        self::assertSame(1, $second->runs);
    }

    public function testRunningAgainAppliesNothing(): void
    {
        $migration = new RecordingMigration('001_first');

        $this->runner->run('core', [$migration]);
        $ran = $this->runner->run('core', [$migration]);

        self::assertSame([], $ran);
        self::assertSame(1, $migration->runs);
        self::assertSame(['001_first'], $this->database->log['core']);
    }

    public function testOnlyTheMigrationsNotYetAppliedRun(): void
    {
        $old = new RecordingMigration('001_old');
        $new = new RecordingMigration('002_new');
        $this->runner->run('core', [$old]);

        $ran = $this->runner->run('core', [$old, $new]);

        self::assertSame(['002_new'], $ran);
        self::assertSame(1, $old->runs);
    }

    public function testPendingReportsWithoutRunningAnything(): void
    {
        $migration = new RecordingMigration('001_first');

        self::assertSame(['001_first'], $this->runner->pending('core', [$migration]));
        self::assertSame(0, $migration->runs);
        self::assertSame([], $this->database->log);
    }

    public function testEachOwnerHasItsOwnVersion(): void
    {
        $migration = new RecordingMigration('001_first');
        $this->runner->run('core', [$migration]);

        self::assertSame([], $this->runner->pending('core', [$migration]));
        self::assertSame(['001_first'], $this->runner->pending('portfolio', [$migration]));
    }

    public function testADuplicateIdIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Migration id declared twice: 001_first');

        $this->runner->pending('core', [new RecordingMigration('001_first'), new RecordingMigration('001_first')]);
    }
}
