<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Schedule;

use JOOservices\Core\Adapter\WordPress\Schedule\SystemClock;
use JOOservices\Core\Adapter\WordPress\Schedule\WordPressScheduledEvents;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Schedule\Recurrence;
use JOOservices\Core\Schedule\ScheduledEvent;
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

    public function testSchedulingASingleEventAsksWordPressAndDoesNotTouchTheCronArray(): void
    {
        $event = (new WordPressScheduledEvents())->schedule('h', [1, 'a'], 100, null);

        self::assertSame(['next', 'single'], CronProbe::$calls);
        self::assertSame([
            ['timestamp' => 100, 'hook' => 'h', 'args' => [1, 'a'], 'wpError' => false],
        ], CronProbe::$singles);
        self::assertSame([], CronProbe::$recurring);
        self::assertSame(0, CronProbe::$cronReads);
        self::assertInstanceOf(ScheduledEvent::class, $event);
        self::assertSame('h', $event->hook);
        self::assertSame([1, 'a'], $event->args);
        self::assertSame(100, $event->nextRun);
        self::assertNull($event->recurrence);
        self::assertSame(md5(serialize([1, 'a'])), $event->signature);
    }

    public function testSchedulingARecurringEventUsesTheIntervalWordPressAlreadyHas(): void
    {
        $event = (new WordPressScheduledEvents())->schedule('h', [], 100, 'hourly');

        self::assertSame(['next', 'recurring'], CronProbe::$calls);
        self::assertSame([
            [
                'timestamp' => 100,
                'recurrence' => 'hourly',
                'hook' => 'h',
                'args' => [],
                'wpError' => false,
            ],
        ], CronProbe::$recurring);
        self::assertInstanceOf(ScheduledEvent::class, $event);
        self::assertEquals(new Recurrence('hourly', 3600), $event->recurrence);
        self::assertSame(0, CronProbe::$cronReads);
    }

    public function testAnEventThatAlreadyExistsIsNotScheduledAgain(): void
    {
        CronProbe::$next = 50;

        self::assertNull((new WordPressScheduledEvents())->schedule('h', ['a'], 100, 'no-such-schedule'));
        self::assertSame(['next'], CronProbe::$calls);
        self::assertSame(0, CronProbe::$cronReads);
    }

    public function testAScheduleWordPressCannotRunIsRefusedBeforeAnythingIsWritten(): void
    {
        try {
            (new WordPressScheduledEvents())->schedule('h', [], 100, 'no-such-schedule');
            self::fail('An unknown schedule was written.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.validation_failed', $refusal->problemCode());
            self::assertSame('/recurrence', $refusal->fieldErrors()[0]->path());
        }

        self::assertSame(['next'], CronProbe::$calls);
    }

    public function testAScheduleWithNoIntervalIsRefused(): void
    {
        CronProbe::$schedules = ['hourly' => ['display' => 'Hourly']];

        $this->expectException(ProblemException::class);

        try {
            (new WordPressScheduledEvents())->schedule('h', [], 100, 'hourly');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.validation_failed', $refusal->problemCode());
            self::assertSame(['next'], CronProbe::$calls);
            throw $refusal;
        }
    }

    public function testWordPressRefusingTheWriteIsAFault(): void
    {
        CronProbe::$singleReturns = false;

        $this->expectException(ProblemException::class);

        try {
            (new WordPressScheduledEvents())->schedule('h', [], 100, null);
        } catch (ProblemException $fault) {
            self::assertSame('joos.internal', $fault->problemCode());
            self::assertSame(['next', 'single'], CronProbe::$calls);
            throw $fault;
        }
    }

    public function testUnschedulingRemovesByHookAndArgumentsAndReportsWhenNothingWasThere(): void
    {
        $events = new WordPressScheduledEvents();

        self::assertFalse($events->unschedule('h', ['a']));
        self::assertSame([['hook' => 'h', 'args' => ['a'], 'wpError' => false]], CronProbe::$cleared);

        CronProbe::$clearedResult = 2;
        self::assertTrue($events->unschedule('h', [1]));
        self::assertSame(0, CronProbe::$cronReads);
    }

    public function testUnschedulingThatWordPressRefusesIsAFault(): void
    {
        CronProbe::$clearedResult = false;

        $this->expectException(ProblemException::class);

        try {
            (new WordPressScheduledEvents())->unschedule('h', []);
        } catch (ProblemException $fault) {
            self::assertSame('joos.internal', $fault->problemCode());
            throw $fault;
        }
    }

    public function testReschedulingClearsTheOldEventBeforeStoringTheNewOne(): void
    {
        CronProbe::$next = 100;
        CronProbe::$clearedResult = 1;

        $event = (new WordPressScheduledEvents())->reschedule('h', ['a'], 300, null);

        self::assertSame(['next', 'clear', 'single'], CronProbe::$calls);
        self::assertSame([['hook' => 'h', 'args' => ['a'], 'wpError' => false]], CronProbe::$cleared);
        self::assertInstanceOf(ScheduledEvent::class, $event);
        self::assertSame(300, $event->nextRun);
        self::assertNull($event->recurrence);
        self::assertSame(0, CronProbe::$cronReads);
    }

    public function testReschedulingOntoARecurringScheduleStoresThatSchedule(): void
    {
        CronProbe::$next = 100;
        CronProbe::$clearedResult = 1;

        $event = (new WordPressScheduledEvents())->reschedule('h', [], 300, 'hourly');

        self::assertSame(['next', 'clear', 'recurring'], CronProbe::$calls);
        self::assertInstanceOf(ScheduledEvent::class, $event);
        self::assertEquals(new Recurrence('hourly', 3600), $event->recurrence);
    }

    public function testReschedulingAnEventThatIsNotScheduledChangesNothing(): void
    {
        self::assertNull((new WordPressScheduledEvents())->reschedule('h', [], 300, 'no-such-schedule'));
        self::assertSame(['next'], CronProbe::$calls);
        self::assertSame([], CronProbe::$cleared);
    }

    public function testReschedulingOntoAScheduleWordPressCannotRunLeavesTheEventInPlace(): void
    {
        CronProbe::$next = 100;

        $this->expectException(ProblemException::class);

        try {
            (new WordPressScheduledEvents())->reschedule('h', [], 300, 'no-such-schedule');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.validation_failed', $refusal->problemCode());
            self::assertSame(['next'], CronProbe::$calls);
            self::assertSame([], CronProbe::$cleared);
            throw $refusal;
        }
    }

    public function testReschedulingWhenTheClearRemovesNothingIsAFault(): void
    {
        CronProbe::$next = 100;
        CronProbe::$clearedResult = 0;

        $this->expectException(ProblemException::class);

        try {
            (new WordPressScheduledEvents())->reschedule('h', [], 300, null);
        } catch (ProblemException $fault) {
            self::assertSame('joos.internal', $fault->problemCode());
            self::assertSame(['next', 'clear'], CronProbe::$calls);
            self::assertSame([], CronProbe::$singles);
            throw $fault;
        }
    }

    public function testReschedulingWhenWordPressRefusesTheClearIsAFault(): void
    {
        CronProbe::$next = 100;
        CronProbe::$clearedResult = false;

        $this->expectException(ProblemException::class);

        try {
            (new WordPressScheduledEvents())->reschedule('h', [], 300, null);
        } catch (ProblemException $fault) {
            self::assertSame('joos.internal', $fault->problemCode());
            self::assertSame([], CronProbe::$singles);
            throw $fault;
        }
    }

    protected function tearDown(): void
    {
        self::assertSame([], CronProbe::$directWrites, 'The cron option was touched directly.');
        parent::tearDown();
    }
}
