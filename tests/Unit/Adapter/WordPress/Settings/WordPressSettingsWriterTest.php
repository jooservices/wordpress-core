<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Settings;

use JOOservices\Core\Adapter\WordPress\Settings\WordPressSettingsWriter;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressSettingsWriterTest extends TestCase
{
    public function testAStoredValueIsReportedAsAChange(): void
    {
        require_once __DIR__ . '/../../../Fixtures/options.php';
        $GLOBALS['joos_options'] = [];

        self::assertTrue((new WordPressSettingsWriter())->write('blogname', 'Ada'));
        $stored = $GLOBALS['joos_options'];
        self::assertIsArray($stored);
        self::assertSame('Ada', $stored['blogname']);
    }

    public function testWritingTheValueThatIsAlreadyStoredChangesNothing(): void
    {
        require_once __DIR__ . '/../../../Fixtures/options.php';
        $GLOBALS['joos_options'] = ['blogname' => 'Ada'];

        // WordPress answers false here as it does for a refusal, and a caller told its
        // write failed when nothing needed writing would retry for ever.
        self::assertFalse((new WordPressSettingsWriter())->write('blogname', 'Ada'));
    }

    public function testARefusedWriteIsReportedRatherThanReadAsNoChange(): void
    {
        require_once __DIR__ . '/../../../Fixtures/options.php';
        $GLOBALS['joos_options'] = ['blogname' => 'Ada'];
        $GLOBALS['joos_options_refuse'] = ['blogname'];

        $this->expectException(ProblemException::class);

        try {
            (new WordPressSettingsWriter())->write('blogname', 'Grace');
        } catch (ProblemException $failure) {
            self::assertSame('joos.setting.not_written', $failure->problemCode());
            throw $failure;
        }
    }

    public function testAStoredSettingIsRemoved(): void
    {
        require_once __DIR__ . '/../../../Fixtures/options.php';
        $GLOBALS['joos_options'] = ['blogname' => 'Ada', 'blogdescription' => ''];

        self::assertTrue((new WordPressSettingsWriter())->delete('blogname'));
        $stored = $GLOBALS['joos_options'];
        self::assertIsArray($stored);
        self::assertArrayNotHasKey('blogname', $stored);
        self::assertSame('', $stored['blogdescription']);
    }

    public function testAStoredFalseIsRemovedRatherThanReadAsAbsence(): void
    {
        require_once __DIR__ . '/../../../Fixtures/options.php';
        $GLOBALS['joos_options'] = ['show_avatars' => false];

        // WordPress answers false for a missing option. A stored false is a value, and
        // treating it as absence would refuse to remove it and report it missing.
        self::assertTrue((new WordPressSettingsWriter())->delete('show_avatars'));
        $stored = $GLOBALS['joos_options'];
        self::assertIsArray($stored);
        self::assertArrayNotHasKey('show_avatars', $stored);
    }

    public function testAnOptionTheSiteDoesNotStoreIsReportedAsAbsence(): void
    {
        require_once __DIR__ . '/../../../Fixtures/options.php';
        $GLOBALS['joos_options'] = ['blogname' => 'Ada'];

        self::assertFalse((new WordPressSettingsWriter())->delete('blogdescription'));
        self::assertSame(['blogname' => 'Ada'], $GLOBALS['joos_options']);
    }

    public function testARefusedRemovalIsNotReportedAsAbsence(): void
    {
        require_once __DIR__ . '/../../../Fixtures/options.php';
        $GLOBALS['joos_options'] = ['blogname' => 'Ada'];
        $GLOBALS['joos_options_refuse'] = ['blogname'];

        $this->expectException(ProblemException::class);

        try {
            (new WordPressSettingsWriter())->delete('blogname');
        } catch (ProblemException $failure) {
            self::assertSame('joos.setting.not_deleted', $failure->problemCode());
            self::assertSame(['blogname' => 'Ada'], $GLOBALS['joos_options']);
            throw $failure;
        }
    }
}
