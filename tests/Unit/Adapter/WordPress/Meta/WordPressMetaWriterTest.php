<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Meta;

use JOOservices\Core\Adapter\WordPress\Meta\WordPressMetaReader;
use JOOservices\Core\Adapter\WordPress\Meta\WordPressMetaWriter;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressMetaWriterTest extends TestCase
{
    private WordPressMetaReader $reader;

    private WordPressMetaWriter $writer;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/metadata.php';
        $GLOBALS['joos_meta'] = [];
        $GLOBALS['joos_meta_objects'] = [];
        $GLOBALS['joos_meta_reads'] = 0;
        $GLOBALS['joos_meta_updates'] = [];
        $GLOBALS['joos_meta_refuse'] = [];
        $GLOBALS['joos_meta_deletes'] = [];
        $GLOBALS['joos_meta_delete_refuse'] = [];
        $GLOBALS['joos_meta_unreadable'] = false;
        $this->reader = new WordPressMetaReader();
        $this->writer = new WordPressMetaWriter($this->reader);
    }

    public function testANewValueIsStoredThroughUpdateMetadataAndReportedAsAChange(): void
    {
        $this->addObject('post', 7);

        // Adding a key answers the new meta id, an integer, which is still a change.
        self::assertTrue($this->writer->write('post', 7, 'joos_note', 'Ada'));
        self::assertSame('Ada', $this->reader->read('post', 7, 'joos_note'));
        self::assertTrue($this->writer->write('post', 7, 'joos_note', 'Grace'));
        self::assertSame('Grace', $this->reader->read('post', 7, 'joos_note'));
    }

    public function testWritingTheValueThatIsAlreadyStoredChangesNothing(): void
    {
        $this->addObject('term', 7);
        $GLOBALS['joos_meta'] = ['term' => [7 => ['joos_note' => 'Ada']]];

        self::assertFalse($this->writer->write('term', 7, 'joos_note', 'Ada'));
        self::assertSame('Ada', $this->reader->read('term', 7, 'joos_note'));
    }

    public function testARefusedWriteIsReportedRatherThanReadAsNoChange(): void
    {
        $this->addObject('user', 7);
        $GLOBALS['joos_meta'] = ['user' => [7 => ['joos_note' => 'Ada']]];
        $GLOBALS['joos_meta_refuse'] = ['joos_note'];

        try {
            $this->writer->write('user', 7, 'joos_note', 'Grace');
            self::fail('A write the site refused was reported as stored.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.meta.not_written', $failure->problemCode());
            self::assertSame(500, $failure->status());
        }

        self::assertSame('Ada', $this->reader->read('user', 7, 'joos_note'));
    }

    public function testAMissingObjectIsNotFoundAndNothingIsWritten(): void
    {
        try {
            $this->writer->write('comment', 7, 'joos_note', 'Ada');
            self::fail('Meta was written for an object that does not exist.');
        } catch (ProblemException $missing) {
            self::assertSame('joos.not_found', $missing->problemCode());
            self::assertSame(404, $missing->status());
        }

        self::assertSame([], $this->updates());
    }

    public function testAnUnknownObjectTypeNeverReachesUpdateMetadata(): void
    {
        try {
            $this->writer->write('blog', 7, 'joos_note', 'Ada');
            self::fail('An unknown object type was handed to update_metadata.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.internal', $failure->problemCode());
        }

        self::assertSame([], $this->updates());
        self::assertSame(0, $GLOBALS['joos_meta_reads']);
    }

    public function testABackslashSurvivesTheSlashWordPressRemoves(): void
    {
        $this->addObject('post', 7);

        self::assertTrue($this->writer->write('post', 7, 'joos_note', 'joos\\127'));
        self::assertSame('joos\\127', $this->reader->read('post', 7, 'joos_note'));
        self::assertTrue($this->writer->write('post', 7, 'joos_list', ['path' => 'a\\b']));
        self::assertSame(['path' => 'a\\b'], $this->reader->read('post', 7, 'joos_list'));
    }

    public function testANullValueIsStoredAndWritingItAgainChangesNothing(): void
    {
        $this->addObject('comment', 3);

        self::assertTrue($this->writer->write('comment', 3, 'joos_note', null));
        self::assertNull($this->reader->read('comment', 3, 'joos_note'));
        self::assertFalse($this->writer->write('comment', 3, 'joos_note', null));
    }

    public function testAWholeKeyIsRemovedAndReportedAsDeleted(): void
    {
        $this->addObject('post', 7);
        $GLOBALS['joos_meta'] = ['post' => [7 => ['joos_note' => new \JoosMetaRows(['Ada', 'Grace'])]]];

        self::assertTrue($this->writer->delete('post', 7, 'joos_note', 'ignored', false));
        self::assertNull($this->reader->read('post', 7, 'joos_note'));
        self::assertSame([['post', 7, 'joos_note', '', false]], $this->deletes());
    }

    public function testOneValueOfAMultiValueKeyIsRemovedAndTheRestStay(): void
    {
        $this->addObject('term', 7);
        $GLOBALS['joos_meta'] = ['term' => [7 => ['joos_note' => new \JoosMetaRows(['Ada', 'Grace'])]]];

        self::assertTrue($this->writer->delete('term', 7, 'joos_note', 'Ada', true));
        self::assertSame('Grace', $this->reader->read('term', 7, 'joos_note'));
        self::assertFalse($this->writer->delete('term', 7, 'joos_note', 'Ada', true));
        self::assertTrue($this->writer->delete('term', 7, 'joos_note', 'Grace', true));
        self::assertNull($this->reader->read('term', 7, 'joos_note'));
    }

    public function testAValueTheObjectDoesNotHoldRemovesNothing(): void
    {
        $this->addObject('user', 7);
        $GLOBALS['joos_meta'] = ['user' => [7 => ['joos_note' => 'Ada']]];

        self::assertFalse($this->writer->delete('user', 7, 'joos_note', 'Grace', true));
        self::assertSame('Ada', $this->reader->read('user', 7, 'joos_note'));
        self::assertSame([], $this->deletes());
    }

    public function testAMissingKeyRemovesNothingRatherThanFailing(): void
    {
        $this->addObject('comment', 7);

        self::assertFalse($this->writer->delete('comment', 7, 'joos_absent', '', false));
        self::assertSame([], $this->deletes());
    }

    public function testAValueWordPressTreatsAsNoValueNeverReachesDeleteMetadata(): void
    {
        $this->addObject('post', 7);
        $GLOBALS['joos_meta'] = ['post' => [7 => ['joos_note' => 'Ada']]];

        foreach ([null, '', false] as $value) {
            try {
                $this->writer->delete('post', 7, 'joos_note', $value, true);
                self::fail('A value that would widen the delete reached delete_metadata.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }

        self::assertSame('Ada', $this->reader->read('post', 7, 'joos_note'));
        self::assertSame([], $this->deletes());
    }

    public function testARefusedDeleteIsReportedAndTheRowsStay(): void
    {
        $this->addObject('post', 7);
        $GLOBALS['joos_meta'] = ['post' => [7 => ['joos_note' => 'Ada']]];
        $GLOBALS['joos_meta_delete_refuse'] = ['joos_note'];

        try {
            $this->writer->delete('post', 7, 'joos_note', '', false);
            self::fail('A delete the site refused was reported as removed.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.meta.not_deleted', $failure->problemCode());
            self::assertSame(500, $failure->status());
        }

        self::assertSame('Ada', $this->reader->read('post', 7, 'joos_note'));
    }

    public function testAMissingObjectIsNotFoundAndNothingIsDeleted(): void
    {
        try {
            $this->writer->delete('post', 7, 'joos_note', '', false);
            self::fail('Meta was deleted for an object that does not exist.');
        } catch (ProblemException $missing) {
            self::assertSame('joos.not_found', $missing->problemCode());
            self::assertSame(404, $missing->status());
        }

        self::assertSame([], $this->deletes());
    }

    public function testAnUnknownObjectTypeNeverReachesDeleteMetadata(): void
    {
        try {
            $this->writer->delete('blog', 7, 'joos_note', '', false);
            self::fail('An unknown object type was handed to delete_metadata.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.internal', $failure->problemCode());
        }

        self::assertSame([], $this->deletes());
    }

    public function testABackslashInTheKeyAndValueSurvivesTheSlashWordPressRemoves(): void
    {
        $this->addObject('post', 7);

        self::assertTrue($this->writer->write('post', 7, 'joos\\key', 'joos\\127'));
        self::assertTrue($this->writer->delete('post', 7, 'joos\\key', 'joos\\127', true));
        self::assertNull($this->reader->read('post', 7, 'joos\\key'));
    }

    public function testAnUnreadableRowListTellsTheValueIsNotHeld(): void
    {
        $this->addObject('post', 7);
        $GLOBALS['joos_meta'] = ['post' => [7 => ['joos_note' => 'Ada']]];
        $GLOBALS['joos_meta_unreadable'] = true;

        self::assertFalse($this->writer->delete('post', 7, 'joos_note', 'Ada', true));
        self::assertSame([], $this->deletes());
    }

    /**
     * @return array<mixed>
     */
    private function updates(): array
    {
        $updates = $GLOBALS['joos_meta_updates'] ?? [];
        self::assertIsArray($updates);

        return $updates;
    }

    /**
     * @return array<mixed>
     */
    private function deletes(): array
    {
        $deletes = $GLOBALS['joos_meta_deletes'] ?? [];
        self::assertIsArray($deletes);

        return $deletes;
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
