<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Schedule\ScheduleCreateHandler;
use PHPUnit\Framework\TestCase;

/**
 * schedule.create@v1 schedules one event and refuses a second with the same identity.
 */
final class ScheduleCreateHandlerTest extends TestCase
{
    public function testItSchedulesTheEventAndReportsHowLateItIs(): void
    {
        $answer = $this->handler()->handle([
            'hook' => 'h',
            'args' => ['a'],
            'nextRun' => 100,
            'recurrence' => 'hourly',
        ]);

        self::assertSame([
            'hook' => 'h',
            'args' => ['a'],
            'nextRun' => 100,
            'recurrence' => ['schedule' => 'hourly', 'interval' => 3600],
            'overdue' => true,
            'overdueBy' => 50,
        ], $answer);
    }

    public function testASingleEventOmitsItsRecurrenceAndArgumentsDefaultToNone(): void
    {
        $answer = $this->handler()->handle(['hook' => 'h', 'nextRun' => 200, 'recurrence' => null]);

        self::assertIsArray($answer);
        self::assertSame([], $answer['args']);
        self::assertNull($answer['recurrence']);
        self::assertFalse($answer['overdue']);
    }

    public function testAnEventThatAlreadyExistsIsAConflict(): void
    {
        $handler = $this->handler();
        $handler->handle(['hook' => 'h', 'args' => [1], 'nextRun' => 100, 'recurrence' => null]);

        $this->expectException(ProblemException::class);

        try {
            $handler->handle(['hook' => 'h', 'args' => [1], 'nextRun' => 400, 'recurrence' => 'hourly']);
        } catch (ProblemException $refusal) {
            self::assertSame('joos.conflict', $refusal->problemCode());
            throw $refusal;
        }
    }

    public function testTheSameHookWithOtherArgumentsIsADifferentEvent(): void
    {
        $handler = $this->handler();
        $handler->handle(['hook' => 'h', 'args' => [1], 'nextRun' => 100, 'recurrence' => null]);
        $answer = $handler->handle(['hook' => 'h', 'args' => ['1'], 'nextRun' => 100, 'recurrence' => null]);

        self::assertIsArray($answer);
        self::assertSame(['1'], $answer['args']);
    }

    public function testInputThatIsNotAMapIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        $this->handler()->handle(null);
    }

    private function handler(): ScheduleCreateHandler
    {
        return new ScheduleCreateHandler(new FixedEvents([]), new FixedClock(150));
    }
}
