<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaKey;
use JOOservices\Core\Meta\MetaListHandler;
use PHPUnit\Framework\TestCase;

/**
 * meta.list@v1 answers one page of an object's keys, sorted so the cursor is a
 * position rather than a guess.
 */
final class MetaListHandlerTest extends TestCase
{
    public function testItListsTheKeysInOrderWithTheFlagsWordPressGave(): void
    {
        $reader = new RecordingMetaReader(keys: [
            new MetaKey('joos_zeta', false, false),
            new MetaKey('_joos_hidden', false, true),
            new MetaKey('joos_alpha', true, false),
        ]);

        $answer = $this->handler($reader)->handle($this->input());

        self::assertSame(
            [
                'items' => [
                    ['key' => '_joos_hidden', 'registered' => false, 'protected' => true],
                    ['key' => 'joos_alpha', 'registered' => true, 'protected' => false],
                    ['key' => 'joos_zeta', 'registered' => false, 'protected' => false],
                ],
                'next' => null,
            ],
            $answer,
        );
        self::assertSame([['post', 12]], $reader->lists);
    }

    public function testItStartsAfterTheKeyThePreviousPageEndedOn(): void
    {
        $reader = new RecordingMetaReader(keys: [
            new MetaKey('joos_a', false, false),
            new MetaKey('joos_b', false, false),
            new MetaKey('joos_c', false, false),
        ]);

        $answer = $this->handler($reader)->handle($this->input(after: 'joos_b', limit: 2));

        self::assertIsArray($answer);
        self::assertSame(
            [['key' => 'joos_c', 'registered' => false, 'protected' => false]],
            $answer['items'],
        );
        self::assertNull($answer['next']);
    }

    public function testItSaysThereIsAnotherPageWhenRowsRemain(): void
    {
        $reader = new RecordingMetaReader(keys: [
            new MetaKey('joos_a', false, false),
            new MetaKey('joos_b', false, false),
            new MetaKey('joos_c', false, false),
        ]);

        $answer = $this->handler($reader)->handle($this->input(limit: 2));

        self::assertIsArray($answer);
        $items = $answer['items'] ?? null;
        self::assertIsArray($items);
        self::assertCount(2, $items);
        self::assertSame('joos_b', $answer['next']);
    }

    public function testAnEmptyPageHasNoNextCursor(): void
    {
        $reader = new RecordingMetaReader(keys: [new MetaKey('joos_a', false, false)]);

        $answer = $this->handler($reader)->handle($this->input(after: 'joos_z'));

        self::assertSame(['items' => [], 'next' => null], $answer);
    }

    public function testAPageMemberThatPagingWouldHaveAddedIsRequired(): void
    {
        $cases = [
            ['object_type' => 'post', 'object_id' => 12, 'limit' => 2],
            ['object_type' => 'post', 'object_id' => 12, 'after' => 7, 'limit' => 2],
            ['object_type' => 'post', 'object_id' => 12, 'after' => null],
            ['object_type' => 'post', 'object_id' => 12, 'after' => null, 'limit' => '2'],
            ['object_type' => 'post', 'object_id' => 12, 'after' => null, 'limit' => 0],
        ];

        foreach ($cases as $input) {
            $reader = new RecordingMetaReader();

            try {
                $this->handler($reader)->handle($input);
                self::fail('A page without the members paging adds was accepted.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }

            self::assertSame([], $reader->lists);
        }
    }

    public function testANonArrayInputIsAnInternalFault(): void
    {
        $reader = new RecordingMetaReader();

        try {
            $this->handler($reader)->handle('post');
            self::fail('A non-array input was listed.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.internal', $failure->problemCode());
        }

        self::assertSame([], $reader->lists);
    }

    public function testAnInputTheSchemaWouldHaveRefusedNeverReachesTheReader(): void
    {
        $reader = new RecordingMetaReader();

        try {
            $this->handler($reader)->handle([
                'object_type' => 'blog',
                'object_id' => 12,
                'after' => null,
                'limit' => 2,
            ]);
            self::fail('An object type the schema refuses reached the reader.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.internal', $failure->problemCode());
        }

        self::assertSame([], $reader->lists);
    }

    /**
     * @return array<string, mixed>
     */
    private function input(?string $after = null, int $limit = 50): array
    {
        return [
            'object_type' => 'post',
            'object_id' => '12',
            'after' => $after,
            'limit' => $limit,
        ];
    }

    private function handler(RecordingMetaReader $reader): MetaListHandler
    {
        return new MetaListHandler($reader);
    }
}
