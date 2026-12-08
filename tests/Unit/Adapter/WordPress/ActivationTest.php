<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress;

use JOOservices\Core\Adapter\WordPress\Activation;
use JOOservices\Core\Tests\Unit\Fixtures\DbDeltaRecorder;
use PHPUnit\Framework\TestCase;
use wpdb;

final class ActivationTest extends TestCase
{
    private wpdb $wpdb;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once __DIR__ . '/../../Fixtures/wpdb.php';

        if (!defined('ABSPATH')) {
            define('ABSPATH', dirname(__DIR__, 2) . '/Fixtures/wordpress/');
        }
    }

    protected function setUp(): void
    {
        $this->wpdb = new wpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
        DbDeltaRecorder::$calls = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb']);
        DbDeltaRecorder::$calls = [];
    }

    public function testActivationAppliesTheCoreMigrationAndAReportThenFindsNothingPending(): void
    {
        self::assertSame(
            ['2026120401_create_core_tables', '2026120801_module_state_message'],
            Activation::pendingMigrations(),
        );

        $ran = Activation::activate();

        self::assertSame(['2026120401_create_core_tables', '2026120801_module_state_message'], $ran);
        // Six tables, and the module-state table again for the column it gained.
        self::assertCount(7, DbDeltaRecorder::$calls);
    }

    public function testReportingNeverAppliesAnything(): void
    {
        Activation::pendingMigrations();

        self::assertSame([], DbDeltaRecorder::$calls);
    }
}
