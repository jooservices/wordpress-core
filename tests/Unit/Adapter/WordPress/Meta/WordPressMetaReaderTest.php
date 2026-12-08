<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Meta;

use JOOservices\Core\Adapter\WordPress\Meta\WordPressMetaReader;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressMetaReaderTest extends TestCase
{
    private WordPressMetaReader $reader;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/metadata.php';
        $GLOBALS['joos_meta'] = [];
        $GLOBALS['joos_meta_objects'] = [];
        $GLOBALS['joos_meta_reads'] = 0;
        $GLOBALS['joos_meta_unreadable'] = false;
        $GLOBALS['joos_meta_protected'] = [];
        $this->reader = new WordPressMetaReader();
    }

    public function testEachObjectTypeIsFoundOnlyWhenWordPressHasTheObject(): void
    {
        foreach (['post', 'term', 'user', 'comment'] as $type) {
            $this->addObject($type, 7);

            self::assertNull($this->reader->read($type, 7, 'joos_note'));

            try {
                $this->reader->read($type, 8, 'joos_note');
                self::fail($type . ' without an object was treated as a missing key.');
            } catch (ProblemException $missing) {
                self::assertSame('joos.not_found', $missing->problemCode());
                self::assertSame(404, $missing->status());
            }
        }
    }

    public function testAStoredEmptyStringIsNotAMissingKey(): void
    {
        $this->addObject('post', 7);
        $GLOBALS['joos_meta'] = ['post' => [7 => ['joos_empty' => '', 'joos_note' => 'Ada']]];

        self::assertSame('', $this->reader->read('post', 7, 'joos_empty'));
        self::assertSame('Ada', $this->reader->read('post', 7, 'joos_note'));
        self::assertNull($this->reader->read('post', 7, 'joos_missing'));
    }

    public function testAnUnreadableValueIsReportedAsNotFound(): void
    {
        $this->addObject('user', 7);
        $GLOBALS['joos_meta_unreadable'] = true;

        try {
            $this->reader->read('user', 7, 'joos_note');
            self::fail('A value get_metadata refused was returned.');
        } catch (ProblemException $missing) {
            self::assertSame('joos.not_found', $missing->problemCode());
        }
    }

    public function testAnUnknownObjectTypeIsAnInternalFaultAndNeverReadsMetadata(): void
    {
        try {
            $this->reader->read('blog', 7, 'joos_note');
            self::fail('An unknown object type was handed to the metadata API.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.internal', $failure->problemCode());
        }

        self::assertSame(0, $GLOBALS['joos_meta_reads']);
    }

    public function testProtectionIsWhateverWordPressSaysIncludingAKeyWithoutAnUnderscore(): void
    {
        self::assertTrue($this->reader->isProtected('post', '_joos_hidden'));
        self::assertFalse($this->reader->isProtected('post', 'joos_note'));

        $GLOBALS['joos_meta_protected'] = ['joos_plain'];

        self::assertTrue($this->reader->isProtected('term', 'joos_plain'));
        self::assertFalse($this->reader->isProtected('term', 'joos_note'));
    }

    private function addObject(string $type, int $id): void
    {
        $objects = $GLOBALS['joos_meta_objects'] ?? [];
        self::assertIsArray($objects);
        $bucket = $objects[$type] ?? [];
        self::assertIsArray($bucket);
        $bucket[$id] = true;
        $objects[$type] = $bucket;
        $GLOBALS['joos_meta_objects'] = $objects;
    }
}
