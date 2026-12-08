<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Transients;

use JOOservices\Core\Adapter\WordPress\Transients\WordPressTransientReader;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressTransientReaderTest extends TestCase
{
    public function testItReadsTheTransientOfTheCurrentSiteAndAnswersFalseForAMissingOne(): void
    {
        require_once __DIR__ . '/../../../Fixtures/transients.php';
        $GLOBALS['joos_transients'] = ['update_core' => ['value' => '6.0', 'expires_at' => null]];

        $reader = new WordPressTransientReader();

        self::assertSame('6.0', $reader->read('update_core'));
        self::assertFalse($reader->read('no_such_transient'));
    }

    public function testAStoredFalseReadsTheSameAsAnAbsentTransient(): void
    {
        // get_transient cannot tell a stored false from a value that is not there, so
        // the port reports both as false rather than guessing, which would require
        // reading the _transient_* options the port must not touch.
        require_once __DIR__ . '/../../../Fixtures/transients.php';
        $GLOBALS['joos_transients'] = ['update_plugins' => ['value' => false, 'expires_at' => null]];

        $reader = new WordPressTransientReader();

        self::assertFalse($reader->read('update_plugins'));
        self::assertFalse($reader->read('no_such_transient'));
    }
}
