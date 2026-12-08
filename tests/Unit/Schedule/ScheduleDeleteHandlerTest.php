<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Schedule\Recurrence;
use JOOservices\Core\Schedule\ScheduledEvent;
use JOOservices\Core\Schedule\ScheduleDeleteHandler;
use PHPUnit\Framework\TestCase;

/**
 * schedule.delete@v1 unschedules the event named by its hook and arguments.
 */
final class ScheduleDeleteHandlerTest extends TestCase
{
    public function testTheSameHookWithDifferentArgumentsAreNotConfused(): void
    {
        $events = new FixedEvents([
            new ScheduledEvent('h', ['alpha'], 'sa', 10, null),
            new ScheduledEvent('h', ['beta'], 'sb', 20, new Recurrence('hourly', 3600)),
        ]);

        $answer = (new ScheduleDeleteHandler($events))->handle(['hook' => 'h', 'args' => ['beta']]);

        self::assertSame(['hook' => 'h', 'args' => ['beta'], 'deleted' => true], $answer);
        self::assertCount(1, $events->events);
        self::assertSame(['alpha'], $events->events[0]->args);
        self::assertNull($events->events[0]->recurrence);
    }

    public function testArgumentsDefaultToNone(): void
    {
        $events = new FixedEvents([new ScheduledEvent('h', [], 's', 10, null)]);

        $answer = (new ScheduleDeleteHandler($events))->handle(['hook' => 'h']);

        self::assertSame(['hook' => 'h', 'args' => [], 'deleted' => true], $answer);
        self::assertSame([], $events->events);
    }

    public function testAnEventThatIsNotScheduledIsNotFound(): void
    {
        $events = new FixedEvents([new ScheduledEvent('h', ['alpha'], 's', 10, null)]);

        $this->expectException(ProblemException::class);

        try {
            (new ScheduleDeleteHandler($events))->handle(['hook' => 'h', 'args' => ['beta']]);
        } catch (ProblemException $refusal) {
            self::assertSame('joos.schedule.event_not_found', $refusal->problemCode());
            self::assertSame(['alpha'], $events->events[0]->args);
            throw $refusal;
        }
    }

    public function testInputThatIsNotAMapIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        (new ScheduleDeleteHandler(new FixedEvents([])))->handle(null);
    }
}
