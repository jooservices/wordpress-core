<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Schedule;

use JOOservices\Core\Adapter\WordPress\Schedule\WordPressCronSchedules;
use JOOservices\Core\Schedule\DeclaredIntervals;
use JOOservices\Core\Schedule\ScheduleInterval;
use JOOservices\Core\Tests\Unit\Fixtures\WordPressIdentity;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * What WordPress is told when it builds its list of schedules.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressCronSchedulesTest extends TestCase
{
    public function testAC1ADeclaredIntervalIsAddedToWhatWordPressAlreadyHas(): void
    {
        $intervals = new DeclaredIntervals();
        $intervals->add(new ScheduleInterval('every_five_minutes', 300, 'Every five minutes'));

        $answer = (new WordPressCronSchedules($intervals))->add([
            'hourly' => ['interval' => 3600, 'display' => 'Once Hourly'],
        ]);

        self::assertSame(
            [
                'hourly' => ['interval' => 3600, 'display' => 'Once Hourly'],
                'every_five_minutes' => ['interval' => 300, 'display' => 'Every five minutes'],
            ],
            $answer,
        );
    }

    public function testADeclarationNeverReplacesAScheduleThatIsAlreadyThere(): void
    {
        // A module that could redefine hourly would change the cadence of every event
        // on the site, including WordPress's own.
        $intervals = new DeclaredIntervals();
        $intervals->add(new ScheduleInterval('hourly', 600, 'Every ten minutes'));

        $answer = (new WordPressCronSchedules($intervals))->add([
            'hourly' => ['interval' => 3600, 'display' => 'Once Hourly'],
        ]);

        self::assertSame(['hourly' => ['interval' => 3600, 'display' => 'Once Hourly']], $answer);
    }

    public function testAFilterValueThatIsNotAListIsAnsweredWithTheDeclarationsAlone(): void
    {
        $intervals = new DeclaredIntervals();
        $intervals->add(new ScheduleInterval('every_five_minutes', 300, 'Every five minutes'));

        $answer = (new WordPressCronSchedules($intervals))->add('not a list');

        self::assertSame(['every_five_minutes' => ['interval' => 300, 'display' => 'Every five minutes']], $answer);
    }

    public function testASiteWithNoDeclarationChangesNothing(): void
    {
        $schedules = ['daily' => ['interval' => 86400, 'display' => 'Once Daily']];

        self::assertSame($schedules, (new WordPressCronSchedules(new DeclaredIntervals()))->add($schedules));
    }

    public function testItAddsItselfToTheOneFilterWordPressOffers(): void
    {
        require_once __DIR__ . '/../../../Fixtures/wordpress-identity.php';
        WordPressIdentity::$calls = [];

        self::assertTrue((new WordPressCronSchedules(new DeclaredIntervals()))->listen());
        self::assertContains('add_filter:cron_schedules', WordPressIdentity::$calls);
    }

    public function testAHostWithoutTheRegistryFiltersNothingAtAll(): void
    {
        // The registry is optional, and a host that does not hold it declares no
        // interval: the filter is left off rather than added with nothing to answer.
        require_once __DIR__ . '/../../../Fixtures/wordpress-identity.php';
        WordPressIdentity::$calls = [];

        self::assertFalse((new WordPressCronSchedules())->listen());
        self::assertNotContains('add_filter:cron_schedules', WordPressIdentity::$calls);
    }

    public function testWithNoRegistryTheAnswerIsWhatWordPressAlreadyHad(): void
    {
        $schedules = ['daily' => ['interval' => 86400, 'display' => 'Once Daily']];

        self::assertSame($schedules, (new WordPressCronSchedules())->add($schedules));
    }
}
