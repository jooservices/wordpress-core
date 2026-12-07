<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Settings;

use JOOservices\Core\Adapter\WordPress\Settings\WordPressSettingsReader;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressSettingsReaderTest extends TestCase
{
    public function testItReadsTheOptionOfTheCurrentSiteAndAnswersNullForAMissingOne(): void
    {
        require_once __DIR__ . '/../../../Fixtures/options.php';
        $GLOBALS['joos_options'] = ['blogname' => 'Ada', 'empty_option' => false];

        $reader = new WordPressSettingsReader();

        self::assertSame('Ada', $reader->read('blogname'));
        // A stored false is a value, and a missing option is not: a reader that answered
        // false for both would make them indistinguishable to every caller.
        self::assertFalse($reader->read('empty_option'));
        self::assertNull($reader->read('no_such_option'));
    }
}
