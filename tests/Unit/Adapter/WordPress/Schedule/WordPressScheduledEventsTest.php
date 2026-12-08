<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Schedule;

use JOOservices\Core\Adapter\WordPress\Schedule\SystemClock;
use JOOservices\Core\Adapter\WordPress\Schedule\WordPressScheduledEvents;
use JOOservices\Core\Schedule\Recurrence;
use JOOservices\Core\Tests\Unit\Fixtures\CronProbe;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The adapter reads WordPress's cron array; real scheduling is proved in Integration.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressScheduledEventsTest extends TestCase
{
    protected function setUp(): void
    {
        // Declares global functions, so it is loaded inside the test's own process.
        require_once __DIR__ . '/../../../Fixtures/wordpress-cron.php';
        CronProbe::$schedules = ['hourly' => ['interval' => 3600, 'display' => 'Hourly']];
    }

    public function testNothingScheduledIsAnEmptyList(): void
    {
        CronProbe::$cron = false;

        self::assertSame([], (new WordPressScheduledEvents())->all());
    }

    public function testItFlattensTheCronArrayAndSkipsItsVersionMarker(): void
    {
        CronProbe::$cron = [
            100 => [
                'single' => ['sig1' => ['schedule' => false, 'args' => ['x' => 1]]],
                'repeat' => ['sig2' => ['schedule' => 'hourly', 'args' => [], 'interval' => 7200]],
            ],
            200 => ['fallback' => ['sig3' => ['schedule' => 'hourly', 'args' => []]]],
            'version' => 2,
        ];

        $events = (new WordPressScheduledEvents())->all();

        self::assertCount(3, $events);
        self::assertSame(['single', [1], 'sig1', 100, null], [
            $events[0]->hook, $events[0]->args, $events[0]->signature, $events[0]->nextRun, $events[0]->recurrence,
        ]);
        self::assertEquals(new Recurrence('hourly', 7200), $events[1]->recurrence);
        // An entry without its own interval takes the registered schedule's.
        self::assertEquals(new Recurrence('hourly', 3600), $events[2]->recurrence);
    }

    public function testAScheduleWordPressDoesNotKnowHasNoRecurrenceToReport(): void
    {
        CronProbe::$cron = [100 => ['gone' => ['sig' => ['schedule' => 'removed_by_plugin', 'args' => []]]]];

        $events = (new WordPressScheduledEvents())->all();

        self::assertNull($events[0]->recurrence);
    }

    public function testMalformedEntriesAreSkippedRatherThanBreakingTheList(): void
    {
        CronProbe::$cron = [100 => ['odd' => 'not-a-map', 'bare' => ['sig' => 'no-fields']], 200 => 'bad'];

        $events = (new WordPressScheduledEvents())->all();

        self::assertCount(1, $events);
        self::assertSame('bare', $events[0]->hook);
        self::assertSame([], $events[0]->args);
        self::assertNull($events[0]->recurrence);
    }

    public function testArgumentsThatAreNotAListAndAScheduleWithoutAnIntervalAreReadAsNone(): void
    {
        CronProbe::$schedules = ['broken' => ['display' => 'No interval']];
        CronProbe::$cron = [100 => ['h' => ['sig' => ['schedule' => 'broken', 'args' => 'oops']]]];

        $events = (new WordPressScheduledEvents())->all();

        self::assertSame([], $events[0]->args);
        self::assertNull($events[0]->recurrence);
    }

    public function testFindAsksWordPressWithTheHookAndTheArgumentsAndAnswersThatEvent(): void
    {
        CronProbe::$next = 200;
        CronProbe::$cron = [
            100 => ['h' => ['sig1' => ['schedule' => false, 'args' => ['a']]]],
            200 => ['h' => ['sig2' => ['schedule' => false, 'args' => ['b']]]],
        ];

        $event = (new WordPressScheduledEvents())->find('h', ['b']);

        self::assertSame([['b']], CronProbe::$nextArguments);
        self::assertSame('sig2', $event?->signature);
    }

    public function testFindAnswersNullWhenWordPressHasNoSuchEvent(): void
    {
        CronProbe::$next = false;

        self::assertNull((new WordPressScheduledEvents())->find('h', []));
    }

    public function testFindAnswersNullWhenTheEventVanishesBetweenTheTwoReads(): void
    {
        CronProbe::$next = 200;
        CronProbe::$cron = false;

        self::assertNull((new WordPressScheduledEvents())->find('h', []));
    }

    public function testTheSystemClockReadsRealTime(): void
    {
        $before = time();
        $now = (new SystemClock())->now();

        self::assertGreaterThanOrEqual($before, $now);
        self::assertLessThanOrEqual(time(), $now);
    }
}
