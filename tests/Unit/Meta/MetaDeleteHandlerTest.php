<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaDeleteHandler;
use JOOservices\Core\Meta\MetaKeyPolicy;
use PHPUnit\Framework\TestCase;

/**
 * meta.delete@v1 removes the whole key or one value, refuses a protected key
 * before it writes, and reports a missing key as nothing deleted.
 */
final class MetaDeleteHandlerTest extends TestCase
{
    public function testAWholeKeyIsRemovedAndTheAnswerNamesTheScope(): void
    {
        $writer = new RecordingMetaWriter();
        $answer = $this->handler($writer)->handle($this->input());

        self::assertSame(
            [
                'object_type' => 'term',
                'object_id' => 9,
                'key' => 'joos_note',
                'scope' => 'key',
                'value' => null,
                'deleted' => true,
            ],
            $answer,
        );
        self::assertSame([['term', 9, 'joos_note', null, false]], $writer->deletes);
    }

    public function testOneValueIsRemovedAndTheAnswerNamesTheValue(): void
    {
        $writer = new RecordingMetaWriter();
        $answer = $this->handler($writer)->handle($this->input(value: 'Ada', includeValue: true));

        self::assertIsArray($answer);
        self::assertSame('value', $answer['scope']);
        self::assertSame('Ada', $answer['value']);
        self::assertTrue($answer['deleted']);
        self::assertSame([['term', 9, 'joos_note', 'Ada', true]], $writer->deletes);
    }

    public function testAValueWordPressTreatsAsNoValueIsRefusedBeforeTheWriter(): void
    {
        foreach ([null, '', false] as $value) {
            $writer = new RecordingMetaWriter();

            try {
                $this->handler($writer)->handle($this->input(value: $value, includeValue: true));
                self::fail('A delete target WordPress treats as no value reached the writer.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }

            self::assertSame([], $writer->deletes);
        }
    }

    public function testAMissingKeyIsNothingDeletedRatherThanAFailure(): void
    {
        $answer = $this->handler(new RecordingMetaWriter(deleted: false))->handle($this->input());

        self::assertIsArray($answer);
        self::assertFalse($answer['deleted']);
    }

    public function testACredentialIsRemovedButNeverReadBack(): void
    {
        $secret = 'Bearer abc.def';
        $writer = new RecordingMetaWriter();
        $answer = $this->handler($writer)->handle($this->input(value: $secret, includeValue: true));

        self::assertIsArray($answer);
        self::assertSame(Redactor::PLACEHOLDER, $answer['value']);
        self::assertStringNotContainsString($secret, (string) json_encode($answer));
        self::assertSame([['term', 9, 'joos_note', $secret, true]], $writer->deletes);
    }

    public function testAProtectedKeyIsRefusedBeforeAnythingIsRemoved(): void
    {
        $reader = new RecordingMetaReader(protected: true);
        $writer = new RecordingMetaWriter();
        $handler = new MetaDeleteHandler(
            new MetaKeyPolicy($reader, new RecordingActorResolver(), new RecordingPolicyAuthority(false)),
            $writer,
            new Redactor(),
        );

        try {
            $handler->handle($this->input(key: '_joos_hidden'));
            self::fail('The handler removed a protected key the actor may not use.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.meta.protected', $refusal->problemCode());
        }

        self::assertSame([], $writer->deletes);
    }

    public function testAnInputTheSchemaWouldHaveRefusedNeverReachesTheWriter(): void
    {
        foreach (
            [
                ['object_type' => 'post', 'object_id' => 4],
                ['object_type' => 'blog', 'object_id' => 4, 'key' => 'joos_note'],
                'post',
                null,
            ] as $input
        ) {
            $writer = new RecordingMetaWriter();

            try {
                $this->handler($writer)->handle($input);
                self::fail('The handler accepted an input the schema would have refused.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }

            self::assertSame([], $writer->deletes);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function input(
        string $key = 'joos_note',
        mixed $value = 'Ada',
        bool $includeValue = false,
    ): array {
        $input = [
            'object_type' => 'term',
            'object_id' => 9,
            'key' => $key,
        ];

        if ($includeValue) {
            $input['value'] = $value;
        }

        return $input;
    }

    private function handler(RecordingMetaWriter $writer): MetaDeleteHandler
    {
        return new MetaDeleteHandler(
            new MetaKeyPolicy(
                new RecordingMetaReader(),
                new RecordingActorResolver(),
                new RecordingPolicyAuthority(true),
            ),
            $writer,
            new Redactor(),
        );
    }
}
