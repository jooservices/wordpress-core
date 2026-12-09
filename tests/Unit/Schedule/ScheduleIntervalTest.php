<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use InvalidArgumentException;
use JOOservices\Core\Schedule\ScheduleInterval;
use PHPUnit\Framework\TestCase;

/**
 * One declared interval. The rules live here, so the manifest, the adapter and any
 * later caller get the same answer about what a schedule may be.
 */
final class ScheduleIntervalTest extends TestCase
{
    public function testAC1ItCarriesTheNameTheLengthAndTheDisplayWordPressNeeds(): void
    {
        $interval = new ScheduleInterval('every_five_minutes', 300, 'Every five minutes');

        self::assertSame('every_five_minutes', $interval->name);
        self::assertSame(300, $interval->interval);
        self::assertSame(
            ['interval' => 300, 'display' => 'Every five minutes'],
            $interval->forWordPress(),
        );
    }

    public function testAC4AnIntervalBelowTheFloorIsRefusedWithTheFloorAndTheReason(): void
    {
        try {
            new ScheduleInterval('every_thirty_seconds', 30, 'Every thirty seconds');
            self::fail('An interval below the floor must be refused.');
        } catch (InvalidArgumentException $refusal) {
            self::assertStringContainsString('30 seconds', $refusal->getMessage());
            self::assertStringContainsString('the floor is 60', $refusal->getMessage());
            // The reason is part of the refusal: an operator has to know why.
            self::assertStringContainsString('lock', $refusal->getMessage());
        }
    }

    public function testTheFloorItselfIsAccepted(): void
    {
        self::assertSame(
            ScheduleInterval::FLOOR_SECONDS,
            (new ScheduleInterval('minutely', ScheduleInterval::FLOOR_SECONDS, 'Every minute'))->interval,
        );
    }

    public function testANameThatIsNotAScheduleKeyIsRefused(): void
    {
        foreach (['', 'Every_Five', '5minutes', 'five minutes', 'five__minutes', 'five-'] as $name) {
            try {
                new ScheduleInterval($name, 300, 'Five');
                self::fail(sprintf('"%s" is not a schedule name.', $name));
            } catch (InvalidArgumentException $refusal) {
                self::assertStringContainsString('not a schedule name', $refusal->getMessage());
            }
        }
    }

    public function testANameWithTheSeparatorsWordPressAllowsIsAccepted(): void
    {
        foreach (['every_five_minutes', 'every.five', 'every-five', 'daily2'] as $name) {
            self::assertSame($name, (new ScheduleInterval($name, 300, 'Five'))->name);
        }
    }

    public function testAnIntervalWithNoDisplayNameIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no display name');

        new ScheduleInterval('every_five_minutes', 300, '   ');
    }
}
