<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Schedule\DeclaredIntervals;
use JOOservices\Core\Schedule\ScheduleInterval;
use PHPUnit\Framework\TestCase;

/**
 * What the modules of this site declared, held between their boot and the moment
 * WordPress asks.
 */
final class DeclaredIntervalsTest extends TestCase
{
    public function testItHoldsWhatWasDeclaredByName(): void
    {
        $intervals = new DeclaredIntervals();
        $five = new ScheduleInterval('every_five_minutes', 300, 'Every five minutes');
        $ten = new ScheduleInterval('every_ten_minutes', 600, 'Every ten minutes');

        $intervals->add($five);
        $intervals->add($ten);

        self::assertSame(['every_five_minutes' => $five, 'every_ten_minutes' => $ten], $intervals->all());
    }

    public function testASiteWhereNoModuleDeclaredAnythingHoldsNothing(): void
    {
        self::assertSame([], (new DeclaredIntervals())->all());
    }
}
