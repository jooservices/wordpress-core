<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Migration;

use JOOservices\Core\Persistence\Migration\CoreTables;
use PHPUnit\Framework\TestCase;

final class CoreTablesTest extends TestCase
{
    public function testTheSixCoreTablesCarryTheJoosPrefix(): void
    {
        self::assertSame(
            [
                'joos_jobs',
                'joos_audit',
                'joos_tokens',
                'joos_idempotency',
                'joos_schema_versions',
                'joos_module_state',
            ],
            CoreTables::all(),
        );
    }
}
