<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel\Compat;

use JOOservices\Core\Kernel\Compat\VersionGuard;
use PHPUnit\Framework\TestCase;

final class VersionGuardTest extends TestCase
{
    public function testReportsEachDeclaredFloor(): void
    {
        $cases = [
            'both floors' => [80300, '8.3.0', '6.9', true, true],
            'wordpress patch of the floor' => [80300, '8.3.0', '6.9.0', true, true],
            'wordpress 6.10' => [80400, '8.4.0', '6.10', true, true],
            'wordpress 7' => [80512, '8.5.12', '7.1.5', true, true],
            'php just below the floor' => [80299, '8.2.99', '7.1.5', false, true],
            'wordpress just below the floor' => [80300, '8.3.0', '6.8.9', true, false],
            'wordpress prerelease' => [80300, '8.3.0', '6.9-beta1', true, false],
            'wordpress missing' => [80300, '8.3.0', null, true, false],
            'wordpress empty' => [80300, '8.3.0', '', true, false],
            'both below' => [80000, '8.0.0', '6.8', false, false],
        ];

        foreach ($cases as $label => $case) {
            [$phpVersionId, $phpVersion, $wordpressVersion, $phpSupported, $wordpressSupported] = $case;
            $guard = new VersionGuard($phpVersionId, $phpVersion, $wordpressVersion);

            self::assertSame($phpVersionId, $guard->phpVersionId(), $label);
            self::assertSame($phpVersion, $guard->phpVersion(), $label);
            self::assertSame($wordpressVersion, $guard->wordpressVersion(), $label);
            self::assertSame($phpSupported, $guard->phpIsSupported(), $label);
            self::assertSame($wordpressSupported, $guard->wordpressIsSupported(), $label);
            self::assertSame($phpSupported && $wordpressSupported, $guard->isSupported(), $label);
        }
    }

    public function testDeclaresThePackageFloors(): void
    {
        self::assertSame('8.3.0', VersionGuard::MINIMUM_PHP);
        self::assertSame(80300, VersionGuard::MINIMUM_PHP_ID);
        self::assertSame('6.9', VersionGuard::MINIMUM_WORDPRESS);
    }
}
