<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Audit;

use JOOservices\Core\Adapter\WordPress\Audit\WordPressAuditLog;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressAuditLogTest extends TestCase
{
    public function testTheFailureGoesToTheSitesOwnLogUnderCoresName(): void
    {
        // error_log is where WordPress already sends its errors, so an operator needs no
        // second place to look; the test reads the file the runtime was pointed at.
        $file = tempnam(sys_get_temp_dir(), 'joos-log-');
        self::assertIsString($file);
        ini_set('error_log', $file);

        (new WordPressAuditLog())->failure('the audit row was not written');

        $written = (string) file_get_contents($file);
        unlink($file);

        self::assertStringContainsString('JOOservices Core: the audit row was not written', $written);
    }
}
