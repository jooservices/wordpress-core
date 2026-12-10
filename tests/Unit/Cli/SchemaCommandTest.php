<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Cli;

use JOOservices\Core\Cli\CommandLine;
use JOOservices\Core\Cli\DoctorCommand;
use JOOservices\Core\Cli\MigrateCommand;
use JOOservices\Core\Persistence\Migration\MigrationRegistry;
use JOOservices\Core\Persistence\Migration\MigrationRunner;
use JOOservices\Core\Persistence\Migration\SchemaVersionStore;
use JOOservices\Core\Tests\Unit\Persistence\Migration\FakeDatabase;
use JOOservices\Core\Tests\Unit\Persistence\Migration\RecordingMigration;
use JOOservices\Core\Tests\Unit\Status\StatusReaderFactory;
use PHPUnit\Framework\TestCase;

final class SchemaCommandTest extends TestCase
{
    private FakeDatabase $database;

    private MigrationRegistry $registry;

    private MigrationRunner $runner;

    private RecordingMigration $coreApplied;

    private RecordingMigration $corePending;

    private RecordingMigration $portfolioPending;

    protected function setUp(): void
    {
        $this->database = new FakeDatabase();
        $this->database->tables['wp_joos_schema_versions'] = true;
        $store = new SchemaVersionStore($this->database);
        $this->coreApplied = new RecordingMigration('001_applied');
        $this->corePending = new RecordingMigration('002_pending');
        $this->portfolioPending = new RecordingMigration('004_portfolio');
        $store->record('core', '001_applied');
        $this->registry = new MigrationRegistry();
        $this->registry->register('core', [$this->corePending, $this->coreApplied]);
        $this->registry->register('portfolio', [$this->portfolioPending]);
        $this->runner = new MigrationRunner($this->database, $store);
    }

    public function testDoctorReportsEveryOwnerAndChangesNothing(): void
    {
        $doctor = new DoctorCommand(StatusReaderFactory::of($this->runner, $this->registry, $this->database));
        $lines = $this->lines($doctor->execute()->lines());

        self::assertSame(
            [
                ['warning', 'core: pending 002_pending.'],
                ['warning', 'portfolio: pending 004_portfolio.'],
            ],
            $lines,
        );
        self::assertSame(0, $this->corePending->runs);
        self::assertSame(0, $this->portfolioPending->runs);
        self::assertSame(['core' => ['001_applied']], $this->database->log);
        self::assertSame([], $this->database->schemas);
    }

    public function testDoctorSaysWhenNoOwnerIsRegistered(): void
    {
        $doctor = new DoctorCommand(
            StatusReaderFactory::of($this->runner, new MigrationRegistry(), $this->database),
        );

        self::assertSame(
            [['warning', 'No schema owners are registered.']],
            $this->lines($doctor->execute()->lines()),
        );
    }

    public function testDoctorSaysWhenAnOwnerIsUpToDate(): void
    {
        $this->runner->run('portfolio', [$this->portfolioPending]);
        $registry = new MigrationRegistry();
        $registry->register('portfolio', [$this->portfolioPending]);
        $doctor = new DoctorCommand(StatusReaderFactory::of($this->runner, $registry, $this->database));

        self::assertSame(
            [['success', 'portfolio: up to date.']],
            $this->lines($doctor->execute()->lines()),
        );
        self::assertSame(1, $this->portfolioPending->runs);
    }

    public function testAC3MigrateAppliesPendingMigrationsAndReportsWhatItDid(): void
    {
        $command = new MigrateCommand($this->runner, $this->registry);

        $first = $command->execute();

        self::assertSame(
            ['core' => ['002_pending'], 'portfolio' => ['004_portfolio']],
            $this->applied($first->applied()),
        );
        self::assertSame(
            [
                ['success', 'Applied core: 002_pending.'],
                ['success', 'Applied portfolio: 004_portfolio.'],
            ],
            $this->lines($first->lines()),
        );
        self::assertSame(0, $this->coreApplied->runs);
        self::assertSame(1, $this->corePending->runs);
        self::assertSame(1, $this->portfolioPending->runs);
        self::assertSame(
            ['core' => ['001_applied', '002_pending'], 'portfolio' => ['004_portfolio']],
            $this->database->log,
        );

        $second = $command->execute();

        self::assertSame([], $second->applied());
        self::assertSame(
            [['success', 'No migrations were pending.']],
            $this->lines($second->lines()),
        );
        self::assertSame(1, $this->corePending->runs);
        self::assertSame(1, $this->portfolioPending->runs);
    }

    public function testMigrateSkipsAnOwnerThatHasNothingPending(): void
    {
        $registry = new MigrationRegistry();
        $registry->register('core', [$this->coreApplied]);
        $registry->register('portfolio', [$this->portfolioPending]);

        $result = (new MigrateCommand($this->runner, $registry))->execute();

        self::assertSame(['portfolio' => ['004_portfolio']], $this->applied($result->applied()));
        self::assertSame(0, $this->coreApplied->runs);
        self::assertSame(['core' => ['001_applied'], 'portfolio' => ['004_portfolio']], $this->database->log);
    }

    /**
     * @param list<CommandLine> $lines
     * @return list<array{0: string, 1: string}>
     */
    private function lines(array $lines): array
    {
        $rendered = [];

        foreach ($lines as $line) {
            $rendered[] = [$line->level(), $line->text()];
        }

        return $rendered;
    }

    /**
     * @param list<\JOOservices\Core\Persistence\Migration\OwnerMigrations> $applied
     * @return array<string, list<string>>
     */
    private function applied(array $applied): array
    {
        $owners = [];

        foreach ($applied as $owner) {
            $owners[$owner->owner()] = $owner->ids();
        }

        return $owners;
    }
}
