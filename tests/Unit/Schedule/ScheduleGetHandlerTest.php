<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Schedule\Recurrence;
use JOOservices\Core\Schedule\ScheduledEvent;
use JOOservices\Core\Schedule\ScheduleGetHandler;
use PHPUnit\Framework\TestCase;

/**
 * schedule.get@v1 reads one event by hook and arguments.
 */
final class ScheduleGetHandlerTest extends TestCase
{
    public function testItAnswersTheEventForTheHookAndArgumentsWithItsDelay(): void
    {
        $handler = $this->handler(new ScheduledEvent('h', ['a'], 's', 100, new Recurrence('hourly', 3600)), 160);

        self::assertSame([
            'hook' => 'h',
            'args' => ['a'],
            'nextRun' => 100,
            'recurrence' => ['schedule' => 'hourly', 'interval' => 3600],
            'overdue' => true,
            'overdueBy' => 60,
        ], $handler->handle(['hook' => 'h', 'args' => ['a']]));
    }

    public function testTheArgumentsDefaultToNoneForAnEventScheduledWithoutAny(): void
    {
        $handler = $this->handler(new ScheduledEvent('h', [], 's', 100, null), 0);

        $body = $handler->handle(['hook' => 'h']);

        self::assertIsArray($body);
        self::assertSame('h', $body['hook']);
        self::assertFalse($body['overdue']);
    }

    public function testTheSameHookWithOtherArgumentsIsAnotherEventAndIsNotFound(): void
    {
        $handler = $this->handler(new ScheduledEvent('h', ['a'], 's', 100, null), 0);

        $this->expectException(ProblemException::class);

        try {
            $handler->handle(['hook' => 'h', 'args' => ['b']]);
        } catch (ProblemException $refusal) {
            self::assertSame('joos.schedule.event_not_found', $refusal->problemCode());
            throw $refusal;
        }
    }

    public function testInputWithoutAHookIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        $this->handler(null, 0)->handle(['args' => []]);
    }

    public function testArgumentsThatAreNotAListAreAFault(): void
    {
        $this->expectException(ProblemException::class);

        $this->handler(null, 0)->handle(['hook' => 'h', 'args' => ['k' => 'v']]);
    }

    public function testInputThatIsNotAMapIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        $this->handler(null, 0)->handle(null);
    }

    private function handler(?ScheduledEvent $event, int $now): ScheduleGetHandler
    {
        return new ScheduleGetHandler(new FixedEvents($event === null ? [] : [$event]), new FixedClock($now));
    }
}
