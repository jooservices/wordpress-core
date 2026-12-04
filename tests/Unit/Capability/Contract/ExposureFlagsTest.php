<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Contract;

use InvalidArgumentException;
use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use PHPUnit\Framework\TestCase;

final class ExposureFlagsTest extends TestCase
{
    public function testRecordsTransportExposureAndAbilitiesRestMetadata(): void
    {
        $abilities = new AbilityExposure(true, true);
        $exposure = new ExposureFlags(true, $abilities, true);

        self::assertTrue($exposure->rest);
        self::assertSame($abilities, $exposure->abilities);
        self::assertTrue($exposure->abilities->enabled);
        self::assertTrue($exposure->abilities->showInRest);
        self::assertTrue($exposure->wpCli);
    }

    public function testAbilitiesCanBeEnabledWithoutShowingInRest(): void
    {
        $exposure = new ExposureFlags(false, new AbilityExposure(true, false), false);

        self::assertFalse($exposure->rest);
        self::assertTrue($exposure->abilities->enabled);
        self::assertFalse($exposure->abilities->showInRest);
        self::assertFalse($exposure->wpCli);
    }

    public function testHiddenAbilitiesDoNotShowInRest(): void
    {
        $exposure = new ExposureFlags(false, new AbilityExposure(false, false), false);

        self::assertFalse($exposure->abilities->enabled);
        self::assertFalse($exposure->abilities->showInRest);
    }

    public function testCannotSetShowInRestForDisabledAbilities(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AbilityExposure(false, true);
    }
}
