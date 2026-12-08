<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Retention;

use JOOservices\Core\Adapter\WordPress\Retention\RetentionSchedule;
use JOOservices\Core\Tests\Unit\Fixtures\CronProbe;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RetentionScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        // Declares global functions, so it is loaded inside the test's own process.
        require_once __DIR__ . '/../../../Fixtures/wordpress-cron.php';
    }

    public function testItHooksTheRunAndSchedulesADailyEventWhenNoneExists(): void
    {
        CronProbe::$next = false;

        RetentionSchedule::register();

        self::assertSame(
            [[RetentionSchedule::HOOK, [RetentionSchedule::class, 'run']]],
            CronProbe::$actions,
        );
        self::assertCount(1, CronProbe::$scheduled);
        self::assertSame(['daily', RetentionSchedule::HOOK], array_slice(CronProbe::$scheduled[0], 1));
    }

    public function testItDoesNotScheduleASecondEventWhenOneIsAlreadyDue(): void
    {
        CronProbe::$next = 1_800_000_000;

        RetentionSchedule::register();

        self::assertCount(1, CronProbe::$actions);
        self::assertSame([], CronProbe::$scheduled);
    }
}
