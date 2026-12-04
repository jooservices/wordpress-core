<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress;

use JOOservices\Core\Adapter\WordPress\RuntimeVersions;
use PHPUnit\Framework\TestCase;

final class RuntimeVersionsTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['wp_version']);
        parent::tearDown();
    }

    public function testReadsTheRunningPhp(): void
    {
        $versions = new RuntimeVersions();

        self::assertSame(PHP_VERSION_ID, $versions->phpVersionId());
        self::assertSame(PHP_VERSION, $versions->phpVersion());
    }

    public function testReadsAWordPressVersionString(): void
    {
        $GLOBALS['wp_version'] = '6.8.9';

        self::assertSame('6.8.9', (new RuntimeVersions())->wordpressVersion());
    }

    public function testTreatsAnEmptyWordPressVersionAsMissing(): void
    {
        $GLOBALS['wp_version'] = '';

        self::assertNull((new RuntimeVersions())->wordpressVersion());
    }

    public function testTreatsANonStringWordPressVersionAsMissing(): void
    {
        $GLOBALS['wp_version'] = 68;

        self::assertNull((new RuntimeVersions())->wordpressVersion());
    }

    public function testTreatsAnAbsentWordPressVersionAsMissing(): void
    {
        unset($GLOBALS['wp_version']);

        self::assertNull((new RuntimeVersions())->wordpressVersion());
    }
}
