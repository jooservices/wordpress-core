<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Retention;

use JOOservices\Core\Persistence\DatabaseException;
use JOOservices\Core\Persistence\Migration\CoreTables;
use JOOservices\Core\Persistence\Repository\AuditRepository;
use JOOservices\Core\Persistence\Repository\IdempotencyRepository;
use JOOservices\Core\Persistence\Repository\JobRepository;
use JOOservices\Core\Retention\RetentionPolicy;
use JOOservices\Core\Retention\RetentionService;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ArrayCache;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use PHPUnit\Framework\TestCase;

final class RetentionServiceTest extends TestCase
{
    private ScriptedDatabase $database;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
    }

    public function testEachTableIsEmptiedOfWhatIsPastItsWindowAndTheCountsAreAudited(): void
    {
        // Each table answers with a short batch, so each takes exactly one statement.
        $this->database->affectedSequence = [3, 2, 7, 1];

        $removed = $this->service(new RetentionPolicy([], 10, 5))->run();

        self::assertSame(
            [CoreTables::JOBS => 3, CoreTables::IDEMPOTENCY => 2, CoreTables::AUDIT => 7],
            $removed,
        );
        self::assertCount(4, $this->database->statements);

        [, $arguments] = $this->database->statements[3];
        self::assertSame('wp_joos_audit', $arguments[0]);
        self::assertSame('system:retention', $arguments[1]);
        self::assertSame('core.retention.run', $arguments[2]);
        self::assertSame('ok', $arguments[3]);
        self::assertMatchesRegularExpression('/^retention-[0-9a-f]{16}$/', (string) $arguments[4]);
        self::assertIsInt($arguments[5]);
        self::assertSame(
            '{"removed":{"joos_jobs":3,"joos_idempotency":2,"joos_audit":7}}',
            $arguments[6],
        );
    }

    public function testTheWindowsOfThePolicyReachTheStatements(): void
    {
        $this->database->affectedSequence = [0, 0, 0];

        $this->service(new RetentionPolicy([CoreTables::JOBS => 11, CoreTables::AUDIT => 99], 10, 5))->run();

        self::assertSame(11, $this->database->statements[0][1][3]);
        self::assertSame(7, $this->database->statements[1][1][1]);
        self::assertSame(99, $this->database->statements[2][1][1]);
    }

    public function testABacklogIsRemovedInBatchesNoLargerThanTheBatchSize(): void
    {
        // Jobs: two full batches then a short one. The others have nothing to remove.
        $this->database->affectedSequence = [4, 4, 1, 0, 0];

        $removed = $this->service(new RetentionPolicy([], 4, 10))->run();

        self::assertSame(9, $removed[CoreTables::JOBS]);

        $limits = array_map(
            static fn (array $statement): mixed => end($statement[1]),
            array_slice($this->database->statements, 0, 3),
        );
        self::assertSame([4, 4, 4], $limits);
    }

    public function testARunStopsAtItsBoundEvenWhenRowsRemain(): void
    {
        $this->database->affected = 4;

        $removed = $this->service(new RetentionPolicy([], 4, 2))->run();

        // Two batches of four for each of the three tables, then the audit row.
        self::assertSame(8, $removed[CoreTables::JOBS]);
        self::assertSame(8, $removed[CoreTables::IDEMPOTENCY]);
        self::assertSame(8, $removed[CoreTables::AUDIT]);
        self::assertCount(7, $this->database->statements);
    }

    public function testAFailurePartWayStillAuditsWhatWasRemovedAndIsRaisedAgain(): void
    {
        $failure = new DatabaseException('The statement failed: down');
        $this->database->affectedSequence = [3, $failure, 1];

        try {
            $this->service(new RetentionPolicy([], 10, 5))->run();
            self::fail('The failure was swallowed.');
        } catch (DatabaseException $raised) {
            self::assertSame($failure, $raised);
        }

        self::assertCount(3, $this->database->statements);
        [, $arguments] = $this->database->statements[2];
        self::assertSame('error', $arguments[3]);
        self::assertSame('{"removed":{"joos_jobs":3}}', $arguments[6]);
    }

    private function service(RetentionPolicy $policy): RetentionService
    {
        return new RetentionService(
            new AuditRepository($this->database),
            new JobRepository($this->database),
            new IdempotencyRepository($this->database, new ArrayCache()),
            $policy,
        );
    }
}
