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
