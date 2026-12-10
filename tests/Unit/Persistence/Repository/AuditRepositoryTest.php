<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Repository;

use JOOservices\Core\Persistence\Repository\AuditRepository;
use PHPUnit\Framework\TestCase;

final class AuditRepositoryTest extends TestCase
{
    private ScriptedDatabase $database;

    private AuditRepository $audit;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->audit = new AuditRepository($this->database);
    }

    public function testAppendSendsEveryValueAsAnArgumentOnTheResolvedTable(): void
    {
        $this->audit->append('user:7', 'orders.create', 'allowed', 'req-1', 12, '{"a":1}');

        self::assertCount(1, $this->database->statements);
        [$sql, $arguments] = $this->database->statements[0];
        self::assertStringStartsWith('INSERT INTO %i', $sql);
        self::assertSame(['wp_joos_audit', 'user:7', 'orders.create', 'allowed', 'req-1', 12, '{"a":1}'], $arguments);
        self::assertStringNotContainsString('orders.create', $sql);
    }

    public function testTheTableFollowsTheSiteOnEveryCall(): void
    {
        $this->audit->append('a', 'c', 'ok', 'r', 0);
        $this->database->prefix = 'wp_3_';
        $this->audit->append('a', 'c', 'ok', 'r', 0);

        self::assertSame('wp_joos_audit', $this->database->statements[0][1][0]);
        self::assertSame('wp_3_joos_audit', $this->database->statements[1][1][0]);
        self::assertSame('', $this->database->statements[1][1][6]);
    }

    public function testRecentByCapabilityAsksForTheCapabilityAndAtLeastOneRow(): void
    {
        $this->database->queuedRows = [['id' => '9', 'capability' => 'orders.create']];

        self::assertSame($this->database->queuedRows, $this->audit->recentByCapability('orders.create', 0));
        self::assertSame(['wp_joos_audit', 'orders.create', 1], $this->database->statements[0][1]);

        $this->audit->recentByCapability('orders.create');

        self::assertSame(['wp_joos_audit', 'orders.create', 50], $this->database->statements[1][1]);
    }

    public function testByRequestIdReadsEveryRowOfTheRequest(): void
    {
        $this->database->queuedRows = [['id' => '1'], ['id' => '2']];

        self::assertSame($this->database->queuedRows, $this->audit->byRequestId('req-1'));
        self::assertSame(['wp_joos_audit', 'req-1'], $this->database->statements[0][1]);
    }

    public function testAPageIsReadNewestFirstWithNothingNarrowingItByDefault(): void
    {
        $this->database->queuedRows = [['id' => '9'], ['id' => '8']];

        self::assertSame($this->database->queuedRows, $this->audit->page([], null, 2));

        [$sql, $arguments] = $this->database->statements[0];
        self::assertStringContainsString('ORDER BY id DESC LIMIT %d', $sql);
        // Every optional condition is off: a position of 0 and empty texts.
        self::assertSame(['wp_joos_audit', 0, 0, '', '', '', '', '', '', 2], $arguments);
    }

    public function testAPageStartsBelowTheRowTheCursorStoppedAt(): void
    {
        // The position is a row id, never an offset: an offset moves when a row is
        // appended, and an id does not, so a walk keeps its place while the trail grows.
        $this->audit->page([], 40, 10);

        self::assertSame(['wp_joos_audit', 40, 40, '', '', '', '', '', '', 10], $this->database->statements[0][1]);
    }

    public function testEachFilterNarrowsAndTogetherTheyNarrowFurther(): void
    {
        $this->audit->page(['actor' => 'user:7'], null, 5);
        $this->audit->page(['capability' => 'settings.set@v1'], null, 5);
        $this->audit->page(['request_id' => 'req-1'], null, 5);
        $this->audit->page(
            ['request_id' => 'req-1', 'actor' => 'user:7', 'capability' => 'settings.set@v1'],
            12,
            5,
        );

        // Each value is sent twice, once to switch its condition on and once to compare
        // with, and in the same slots whatever order the caller named the filters in.
        self::assertSame(
            ['wp_joos_audit', 0, 0, 'user:7', 'user:7', '', '', '', '', 5],
            $this->database->statements[0][1],
        );
        self::assertSame(
            ['wp_joos_audit', 0, 0, '', '', 'settings.set@v1', 'settings.set@v1', '', '', 5],
            $this->database->statements[1][1],
        );
        self::assertSame(
            ['wp_joos_audit', 0, 0, '', '', '', '', 'req-1', 'req-1', 5],
            $this->database->statements[2][1],
        );
        self::assertSame(
            ['wp_joos_audit', 12, 12, 'user:7', 'user:7', 'settings.set@v1', 'settings.set@v1', 'req-1', 'req-1', 5],
            $this->database->statements[3][1],
        );
    }

    public function testTheStatementTextIsTheSameForEveryCallAndNoValueReachesIt(): void
    {
        $this->audit->page([], null, 3);
        $this->audit->page(['actor' => "x' OR 1=1 --", 'capability' => 'c', 'request_id' => 'r'], 7, 3);

        self::assertSame($this->database->statements[0][0], $this->database->statements[1][0]);
        self::assertStringNotContainsString('OR 1=1', $this->database->statements[1][0]);
        self::assertContains("x' OR 1=1 --", $this->database->statements[1][1]);
    }

    public function testAPageIsNeverAskedForLessThanOneRow(): void
    {
        $this->audit->page([], null, 0);

        self::assertSame(1, $this->database->statements[0][1][9]);
    }

    public function testRowsPastTheWindowAreDeletedOldestFirstInABoundedBatch(): void
    {
        $this->database->affected = 4;

        self::assertSame(4, $this->audit->deleteOlderThan(180, 500));

        [$sql, $arguments] = $this->database->statements[0];
        self::assertStringContainsString('created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)', $sql);
        self::assertStringContainsString('ORDER BY id ASC LIMIT %d', $sql);
        self::assertSame(['wp_joos_audit', 180, 500], $arguments);
    }
}
