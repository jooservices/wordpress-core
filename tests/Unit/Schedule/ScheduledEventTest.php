<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Schedule;

use JOOservices\Core\Schedule\Recurrence;
use JOOservices\Core\Schedule\ScheduledEvent;
use JOOservices\Core\Schedule\ScheduledEventView;
use PHPUnit\Framework\TestCase;

/**
 * The key orders events the way a list shows them, and the view measures lateness.
 */
final class ScheduledEventTest extends TestCase
{
    public function testKeysOrderByTimeAsANumberNotAsText(): void
    {
        $early = new ScheduledEvent('z_hook', [], 'aa', 999, null);
        $late = new ScheduledEvent('a_hook', [], 'aa', 1000, null);

        // As plain text "999" sorts after "1000"; the padding is what makes it a number.
        self::assertLessThan(0, strcmp($early->key(), $late->key()));
    }

    public function testTwoEventsOnOneHookAtOneTimeWithDifferentArgumentsHaveDifferentKeys(): void
    {
        $one = new ScheduledEvent('h', [1], 'sig-one', 50, null);
        $two = new ScheduledEvent('h', [2], 'sig-two', 50, null);

        self::assertNotSame($one->key(), $two->key());
    }

    public function testAnEventDueInTheFutureIsNotOverdueAndHasNoDelay(): void
    {
        $view = ScheduledEventView::of(new ScheduledEvent('h', [], 's', 200, null), 100);

        self::assertFalse($view['overdue']);
        self::assertSame(0, $view['overdueBy']);
        self::assertNull($view['recurrence']);
    }

    public function testAnEventDueRightNowIsNotOverdue(): void
    {
        $view = ScheduledEventView::of(new ScheduledEvent('h', [], 's', 100, null), 100);

        self::assertFalse($view['overdue']);
        self::assertSame(0, $view['overdueBy']);
    }

    public function testAnEventInThePastReportsTheSecondsItIsLate(): void
    {
        $event = new ScheduledEvent('h', ['a'], 's', 100, new Recurrence('hourly', 3600));

        $view = ScheduledEventView::of($event, 460);

        self::assertTrue($view['overdue']);
        self::assertSame(360, $view['overdueBy']);
        self::assertSame(['schedule' => 'hourly', 'interval' => 3600], $view['recurrence']);
        self::assertSame(['a'], $view['args']);
        self::assertSame(100, $view['nextRun']);
    }
}
