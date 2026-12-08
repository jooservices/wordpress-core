<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Module\FailedModuleReport;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ArrayCache;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use PHPUnit\Framework\TestCase;

final class FailedModuleReportTest extends TestCase
{
    public function testOnlyFailedModulesAreNamedWithTheirMessage(): void
    {
        $database = new ScriptedDatabase();
        $database->queuedRows = [
            ['module' => 'billing', 'state' => 'active', 'version' => '1.0.0', 'message' => null],
            ['module' => 'broken', 'state' => 'failed', 'version' => '1.2.0', 'message' => 'exploded'],
            ['state' => null, 'module' => 'nameless'],
            ['module' => 'quiet', 'state' => 'failed', 'version' => null, 'message' => null],
        ];
        $report = new FailedModuleReport(new ModuleStateRepository($database, new ArrayCache()));

        $failures = $report->failures();

        self::assertSame('broken', $failures[0]->module);
        self::assertSame('1.2.0', $failures[0]->version);
        self::assertSame('exploded', $failures[0]->message);
        self::assertSame('', $failures[1]->version);
        self::assertSame('', $failures[1]->message);
        self::assertSame(
            'Module "broken" failed to boot: exploded Module "quiet" failed to boot: ',
            $report->text(),
        );
    }

    public function testNothingIsSaidWhenEveryModuleBooted(): void
    {
        $report = new FailedModuleReport(new ModuleStateRepository(new ScriptedDatabase(), new ArrayCache()));

        self::assertSame([], $report->failures());
        self::assertSame('', $report->text());
    }
}
