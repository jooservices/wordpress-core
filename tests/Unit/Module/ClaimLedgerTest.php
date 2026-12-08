<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Meta\CoreMetaKeys;
use JOOservices\Core\Meta\MetaKeyDeclaration;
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

    public function testCoreOwnsEveryDeclaredMetaKey(): void
    {
        $ledger = ClaimLedger::core();

        foreach (CoreMetaKeys::declared() as $declaration) {
            self::assertSame(
                CoreMigrations::OWNER,
                $ledger->metaOwner($declaration->objectType, $declaration->key),
            );
        }

        self::assertNull($ledger->metaOwner('post', 'joos_unclaimed'));
        self::assertNull($ledger->metaOwner('user', 'joos_priority'));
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
            [new MetaKeyDeclaration('joos_due', 'post', true, (object) ['type' => 'string'])],
        );

        $next = $core->withModule($module);
        $empty = $core->withModule(new ModuleManifest('shipping', '1.0.0', '*', '^8.3', [], [], [], []));

        self::assertNull($core->tableOwner('joos_invoices'));
        self::assertNull($core->capabilityOwner('invoice.issue@v1'));
        self::assertSame('billing', $next->tableOwner('joos_invoices'));
        self::assertSame('billing', $next->capabilityOwner('invoice.issue@v1'));
        self::assertSame('billing', $next->metaOwner('post', 'joos_due'));
        self::assertNull($core->metaOwner('post', 'joos_due'));
        self::assertSame(CoreMigrations::OWNER, $next->tableOwner(CoreTables::JOBS));
        self::assertNull($empty->tableOwner('joos_invoices'));
        self::assertNull($empty->capabilityOwner('invoice.issue@v1'));
    }

    public function testAC4ADeclaredMetaKeyHasAnOwnerPerObjectType(): void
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
            [new MetaKeyDeclaration('invoice_total', 'post', true, (object) ['type' => 'integer'])],
        );

        $next = $core->withModule($module);

        self::assertNull($core->metaOwner('post', 'invoice_total'));
        self::assertSame('billing', $next->metaOwner('post', 'invoice_total'));
        // The same key on another object type is a different claim.
        self::assertNull($next->metaOwner('term', 'invoice_total'));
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
            [],
            [new ScheduleInterval('every_five_minutes', 300, 'Every five minutes')],
        );

        $next = $core->withModule($module);

        self::assertNull($core->scheduleOwner('every_five_minutes'));
        self::assertSame('billing', $next->scheduleOwner('every_five_minutes'));
        self::assertNull($next->scheduleOwner('every_ten_minutes'));
    }
}
