<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel\Compat;

use JOOservices\Core\Kernel\Compat\AdminNotice;
use JOOservices\Core\Kernel\Compat\VersionGuard;
use PHPUnit\Framework\TestCase;

final class AdminNoticeTest extends TestCase
{
    public function testNamesTheUnmetPhpRequirement(): void
    {
        $guard = new VersionGuard(80227, '8.2.27', '7.1.5');

        self::assertSame(
            'JOOservices WordPress Core requires PHP 8.3.0 or newer. This site is running PHP 8.2.27.',
            (new AdminNotice())->text($guard),
        );
    }

    public function testNamesTheUnmetWordPressRequirement(): void
    {
        $guard = new VersionGuard(80300, '8.3.0', '6.8.9');

        self::assertSame(
            'JOOservices WordPress Core requires WordPress 6.9 or newer. This site is running WordPress 6.8.9.',
            (new AdminNotice())->text($guard),
        );
    }

    public function testNamesAMissingWordPressVersion(): void
    {
        $guard = new VersionGuard(80300, '8.3.0', null);

        self::assertSame(
            'JOOservices WordPress Core requires WordPress 6.9 or newer. '
            . 'The running WordPress version could not be read.',
            (new AdminNotice())->text($guard),
        );
    }

    public function testNamesAnEmptyWordPressVersion(): void
    {
        $guard = new VersionGuard(80300, '8.3.0', '');

        self::assertSame(
            'JOOservices WordPress Core requires WordPress 6.9 or newer. '
            . 'The running WordPress version could not be read.',
            (new AdminNotice())->text($guard),
        );
    }

    public function testNamesEveryUnmetRequirement(): void
    {
        $guard = new VersionGuard(80227, '8.2.27', '6.8.9');

        self::assertSame(
            'JOOservices WordPress Core requires PHP 8.3.0 or newer. This site is running PHP 8.2.27. '
            . 'JOOservices WordPress Core requires WordPress 6.9 or newer. This site is running WordPress 6.8.9.',
            (new AdminNotice())->text($guard),
        );
    }

    public function testStaysEmptyWhenBothRequirementsAreMet(): void
    {
        $guard = new VersionGuard(80512, '8.5.12', '7.1.5');

        self::assertSame('', (new AdminNotice())->text($guard));
    }
}
