<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Schedule\Recurrence;
use JOOservices\Core\Schedule\ScheduledEvent;
use JOOservices\Core\Schedule\ScheduleUpdateHandler;
use PHPUnit\Framework\TestCase;

/**
 * schedule.update@v1 reschedules the event named by its hook and arguments.
 */
final class ScheduleUpdateHandlerTest extends TestCase
{
    public function testTheSameHookWithDifferentArgumentsAreNotConfused(): void
    {
        $events = new FixedEvents([
            new ScheduledEvent('h', ['alpha'], 'sa', 10, null),
            new ScheduledEvent('h', ['beta'], 'sb', 20, new Recurrence('hourly', 3600)),
        ]);
        $answer = (new ScheduleUpdateHandler($events, new FixedClock(0)))->handle([
            'hook' => 'h',
            'args' => ['alpha'],
            'nextRun' => 30,
            'recurrence' => 'daily',
        ]);

        self::assertIsArray($answer);
        self::assertSame(['alpha'], $answer['args']);
        self::assertSame(30, $answer['nextRun']);
        self::assertSame(['schedule' => 'daily', 'interval' => 3600], $answer['recurrence']);
        self::assertSame('h', $events->events[0]->hook);
        self::assertSame(['beta'], $events->events[0]->args);
        self::assertSame(20, $events->events[0]->nextRun);
        self::assertEquals(new Recurrence('hourly', 3600), $events->events[0]->recurrence);
    }

    public function testAnEventThatIsNotScheduledIsNotFound(): void
    {
        $this->expectException(ProblemException::class);

        try {
            (new ScheduleUpdateHandler(new FixedEvents([]), new FixedClock(0)))->handle([
                'hook' => 'h',
                'nextRun' => 30,
                'recurrence' => 'hourly',
            ]);
        } catch (ProblemException $refusal) {
            self::assertSame('joos.schedule.event_not_found', $refusal->problemCode());
            throw $refusal;
        }
    }

    public function testInputThatIsNotAMapIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        (new ScheduleUpdateHandler(new FixedEvents([]), new FixedClock(0)))->handle(null);
    }
}
