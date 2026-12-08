<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Schedule\ScheduleInput;
use PHPUnit\Framework\TestCase;

/**
 * schedule.create@v1, schedule.update@v1 and schedule.delete@v1 read one shape.
 */
final class ScheduleInputTest extends TestCase
{
    public function testItReadsAScheduleAndKeepsTheArgumentTypes(): void
    {
        $input = ['hook' => 'h', 'args' => [1, '1'], 'nextRun' => 100, 'recurrence' => 'hourly'];

        self::assertSame('h', ScheduleInput::hook($input));
        self::assertSame([1, '1'], ScheduleInput::args($input));
        self::assertSame(100, ScheduleInput::nextRun($input));
        self::assertSame('hourly', ScheduleInput::recurrence($input));
    }

    public function testOmittedArgumentsAreNoneAndANullRecurrenceRunsOnce(): void
    {
        $input = ['hook' => 'h', 'nextRun' => 100, 'recurrence' => null];

        self::assertSame([], ScheduleInput::args($input));
        self::assertNull(ScheduleInput::recurrence($input));
    }

    public function testInputThatIsNotAMapIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        ScheduleInput::members('nope');
    }

    public function testAHookThatIsNotAStringIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        ScheduleInput::hook(['hook' => 1]);
    }

    public function testAMissingHookIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        ScheduleInput::hook([]);
    }

    public function testArgumentsThatAreNotAListAreAFault(): void
    {
        $this->expectException(ProblemException::class);

        ScheduleInput::args(['args' => ['k' => 'v']]);
    }

    public function testNullArgumentsAreAFault(): void
    {
        $this->expectException(ProblemException::class);

        ScheduleInput::args(['args' => null]);
    }

    public function testANextRunThatIsNotAnIntegerIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        ScheduleInput::nextRun(['nextRun' => '100']);
    }

    public function testAMissingNextRunIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        ScheduleInput::nextRun([]);
    }

    public function testAMissingRecurrenceIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        ScheduleInput::recurrence(['hook' => 'h']);
    }

    public function testARecurrenceOfTheWrongTypeIsAFault(): void
    {
        $this->expectException(ProblemException::class);

        ScheduleInput::recurrence(['recurrence' => 1]);
    }
}
