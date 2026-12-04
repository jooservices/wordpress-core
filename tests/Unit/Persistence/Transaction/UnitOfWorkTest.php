<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Transaction;

use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Persistence\DatabaseException;
use JOOservices\Core\Persistence\Transaction\TransactionException;
use JOOservices\Core\Persistence\Transaction\UnitOfWork;
use LogicException;
use PHPUnit\Framework\TestCase;
use Throwable;

final class UnitOfWorkTest extends TestCase
{
    private RecordingDatabase $database;

    private UnitOfWork $unit;

    protected function setUp(): void
    {
        $this->database = new RecordingDatabase();
        $this->unit = new UnitOfWork($this->database);
    }

    public function testARequiredBlockCommitsAndReturnsItsResult(): void
    {
        $result = $this->unit->run(TransactionMode::REQUIRED, static fn (): string => 'done');

        self::assertSame('done', $result);
        self::assertSame(['check engines', 'begin', 'commit'], $this->database->calls);
    }

    public function testAFailureRollsBackAndIsRethrownUnchanged(): void
    {
        $failure = new LogicException('after the post');

        try {
            $this->unit->run(TransactionMode::REQUIRED, new FailingWork($failure));
            self::fail('The failure must reach the caller.');
        } catch (LogicException $caught) {
            self::assertSame($failure, $caught);
        }

        self::assertSame(['check engines', 'begin', 'rollback'], $this->database->calls);
    }

    public function testNoneNeverTouchesTheDatabase(): void
    {
        self::assertSame(7, $this->unit->run(TransactionMode::NONE, static fn (): int => 7));
        self::assertSame([], $this->database->calls);
    }

    public function testAnInnerBlockIsASavepointAndNeverCommitsTheOuter(): void
    {
        $this->unit->run(TransactionMode::REQUIRED, function (): void {
            $this->unit->run(TransactionMode::REQUIRED, static fn (): null => null);
            $this->unit->run(TransactionMode::OPTIONAL, static fn (): null => null);
        });

        self::assertSame(
            [
                'check engines', 'begin',
                'savepoint joos_sp_1', 'release joos_sp_1',
                'savepoint joos_sp_1', 'release joos_sp_1',
                'commit',
            ],
            $this->database->calls,
        );
    }

    public function testAnInnerFailureRollsBackToItsSavepointAndTheOuterMayContinue(): void
    {
        $this->unit->run(TransactionMode::REQUIRED, function (): void {
            try {
                $this->unit->run(TransactionMode::REQUIRED, new FailingWork(new LogicException('inner')));
            } catch (LogicException) {
                // The outer block chooses to carry on without the inner work.
            }
        });

        self::assertSame(
            ['check engines', 'begin', 'savepoint joos_sp_1', 'rollback to joos_sp_1', 'commit'],
            $this->database->calls,
        );
    }

    public function testAnInnerFailureThatPropagatesRollsBackTheWholeTransaction(): void
    {
        try {
            $this->unit->run(TransactionMode::REQUIRED, fn (): int => $this->unit->run(
                TransactionMode::REQUIRED,
                fn (): int => $this->unit->run(TransactionMode::REQUIRED, new FailingWork(new LogicException('deep'))),
            ));
            self::fail('The failure must reach the caller.');
        } catch (Throwable $failure) {
            self::assertInstanceOf(LogicException::class, $failure);
            self::assertSame(
                [
                    'check engines', 'begin',
                    'savepoint joos_sp_1', 'savepoint joos_sp_2',
                    'rollback to joos_sp_2', 'rollback to joos_sp_1', 'rollback',
                ],
                $this->database->calls,
            );
        }
    }

    public function testNoneAroundARequiredBlockStillOpensARealTransaction(): void
    {
        $this->unit->run(TransactionMode::NONE, function (): void {
            $this->unit->run(TransactionMode::REQUIRED, static fn (): null => null);
        });

        self::assertSame(['check engines', 'begin', 'commit'], $this->database->calls);
    }

    public function testTheDepthIsRestoredAfterAFailureSoTheNextBlockIsOutermost(): void
    {
        try {
            $this->unit->run(TransactionMode::REQUIRED, new FailingWork(new LogicException('first')));
        } catch (LogicException) {
            // Expected.
        }

        $this->unit->run(TransactionMode::REQUIRED, static fn (): null => null);

        self::assertSame(
            ['check engines', 'begin', 'rollback', 'check engines', 'begin', 'commit'],
            $this->database->calls,
        );
    }

    public function testATableWithoutTransactionsRefusesAndTheWorkNeverRuns(): void
    {
        $this->database->unsupported = ['wp_legacy', 'wp_other'];
        $ran = false;

        try {
            $this->unit->run(TransactionMode::REQUIRED, static function () use (&$ran): void {
                $ran = true;
            });
            self::fail('The unit of work must refuse.');
        } catch (TransactionException $refusal) {
            self::assertStringContainsString('wp_legacy, wp_other', $refusal->getMessage());
            self::assertStringContainsString('InnoDB', $refusal->getMessage());
        }

        self::assertFalse($ran);
        self::assertSame(['check engines'], $this->database->calls);
    }

    public function testAnOptionalBlockRunsWithoutATransactionWhenTheEngineCannotHoldOne(): void
    {
        $this->database->unsupported = ['wp_legacy'];

        self::assertSame('ran', $this->unit->run(TransactionMode::OPTIONAL, static fn (): string => 'ran'));
        self::assertSame(['check engines'], $this->database->calls);
    }

    public function testACommitThatFailsRollsBackAndSurfacesTheCommitFailure(): void
    {
        $this->database->failOn = 'commit';

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('refused commit');

        try {
            $this->unit->run(TransactionMode::REQUIRED, static fn (): null => null);
        } finally {
            self::assertSame(['check engines', 'begin', 'commit', 'rollback'], $this->database->calls);
        }
    }

    public function testARollbackThatFailsIsReportedWithTheOriginalFailureAttached(): void
    {
        $this->database->failOn = 'rollback';
        $original = new LogicException('work failed');

        try {
            $this->unit->run(TransactionMode::REQUIRED, new FailingWork($original));
            self::fail('Expected a failure.');
        } catch (TransactionException $failure) {
            self::assertStringContainsString('refused rollback', $failure->getMessage());
            self::assertSame($original, $failure->getPrevious());
        }
    }
}
