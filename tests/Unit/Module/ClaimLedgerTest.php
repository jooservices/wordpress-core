<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Module\ClaimLedger;
use JOOservices\Core\Schedule\ScheduleInterval;
use JOOservices\Core\Module\ModuleManifest;
use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Persistence\Migration\CoreTables;
use PHPUnit\Framework\TestCase;

final class ClaimLedgerTest extends TestCase
{
    public function testCoreOwnsEveryCoreTableAndNothingElse(): void
    {
        $ledger = ClaimLedger::core();

        foreach (CoreTables::all() as $table) {
            self::assertSame(CoreMigrations::OWNER, $ledger->tableOwner($table), $table);
        }

        self::assertNull($ledger->tableOwner('joos_invoices'));
        self::assertNull($ledger->capabilityOwner('invoice.issue@v1'));
    }

    public function testWithModuleRecordsTheModuleWithoutChangingThePreviousLedger(): void
    {
        $core = ClaimLedger::core();
        $module = new ModuleManifest(
            'billing',
            '1.0.0',
            '*',
            '^8.3',
            ['invoice.issue@v1'],
            ['joos_invoices'],
            [],
        );

        $next = $core->withModule($module);
        $empty = $core->withModule(new ModuleManifest('shipping', '1.0.0', '*', '^8.3', [], [], []));

        self::assertNull($core->tableOwner('joos_invoices'));
        self::assertNull($core->capabilityOwner('invoice.issue@v1'));
        self::assertSame('billing', $next->tableOwner('joos_invoices'));
        self::assertSame('billing', $next->capabilityOwner('invoice.issue@v1'));
        self::assertSame(CoreMigrations::OWNER, $next->tableOwner(CoreTables::JOBS));
        self::assertNull($empty->tableOwner('joos_invoices'));
        self::assertNull($empty->capabilityOwner('invoice.issue@v1'));
    }

    public function testAC3ADeclaredScheduleHasAnOwnerLikeATableDoes(): void
    {
        $core = ClaimLedger::core();
        $module = new ModuleManifest(
            'billing',
            '1.0.0',
            '*',
            '^8.3',
            [],
            [],
            [],
            [new ScheduleInterval('every_five_minutes', 300, 'Every five minutes')],
        );

        $next = $core->withModule($module);

        self::assertNull($core->scheduleOwner('every_five_minutes'));
        self::assertSame('billing', $next->scheduleOwner('every_five_minutes'));
        self::assertNull($next->scheduleOwner('every_ten_minutes'));
    }
}
