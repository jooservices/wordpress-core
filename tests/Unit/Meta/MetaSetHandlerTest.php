<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaKeyPolicy;
use JOOservices\Core\Meta\MetaSetHandler;
use PHPUnit\Framework\TestCase;

/**
 * meta.set@v1 stores the value it was given and refuses a protected key before it writes.
 */
final class MetaSetHandlerTest extends TestCase
{
    public function testItStoresTheValueAndSaysThatSomethingChanged(): void
    {
        $writer = new RecordingMetaWriter();
        $answer = $this->handler($writer)->handle([
            'object_type' => 'term',
            'object_id' => 9,
            'key' => 'joos_note',
            'value' => 'Ada',
        ]);

        self::assertSame(
            ['object_type' => 'term', 'object_id' => 9, 'key' => 'joos_note', 'value' => 'Ada', 'changed' => true],
            $answer,
        );
        self::assertSame([['term', 9, 'joos_note', 'Ada']], $writer->writes);
    }

    public function testStoringTheValueThatIsAlreadyThereChangesNothingAndIsNotAFailure(): void
    {
        $answer = $this->handler(new RecordingMetaWriter(changed: false))->handle([
            'object_type' => 'user',
            'object_id' => '3',
            'key' => 'joos_note',
            'value' => 'Ada',
        ]);

        self::assertIsArray($answer);
        self::assertFalse($answer['changed']);
        self::assertSame(3, $answer['object_id']);
    }

    public function testAStoredNullIsWrittenRatherThanTreatedAsAMissingValue(): void
    {
        $writer = new RecordingMetaWriter();
        $answer = $this->handler($writer)->handle([
            'object_type' => 'comment',
            'object_id' => 2,
            'key' => 'joos_note',
            'value' => null,
        ]);

        self::assertIsArray($answer);
        self::assertNull($answer['value']);
        self::assertSame([['comment', 2, 'joos_note', null]], $writer->writes);
    }

    public function testACredentialIsStoredButNeverReadBack(): void
    {
        $secret = 'Bearer abc.def';
        $writer = new RecordingMetaWriter();
        $answer = $this->handler($writer)->handle([
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
            'value' => $secret,
        ]);

        self::assertIsArray($answer);
        self::assertSame(Redactor::PLACEHOLDER, $answer['value']);
        self::assertStringNotContainsString($secret, (string) json_encode($answer));
        self::assertSame([['post', 4, 'joos_note', $secret]], $writer->writes);
    }

    public function testAProtectedKeyIsRefusedBeforeAnythingIsWritten(): void
    {
        $reader = new RecordingMetaReader(protected: true);
        $writer = new RecordingMetaWriter();
        $handler = new MetaSetHandler(
            new MetaKeyPolicy($reader, new RecordingActorResolver(), new RecordingPolicyAuthority(false)),
            $writer,
            new Redactor(),
        );

        try {
            $handler->handle([
                'object_type' => 'post',
                'object_id' => 4,
                'key' => '_joos_hidden',
                'value' => 'secret',
            ]);
            self::fail('The handler wrote a protected key the actor may not use.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.meta.protected', $refusal->problemCode());
        }

        self::assertSame([], $writer->writes);
        self::assertSame(0, $reader->reads);
    }

    public function testAnInputTheSchemaWouldHaveRefusedNeverReachesTheWriter(): void
    {
        $writer = new RecordingMetaWriter();
        $handler = $this->handler($writer);

        foreach (
            [
                ['object_type' => 'post', 'object_id' => 4, 'key' => 'joos_note'],
                ['object_type' => 'blog', 'object_id' => 4, 'key' => 'joos_note', 'value' => 'Ada'],
                'Ada',
            ] as $input
        ) {
            try {
                $handler->handle($input);
                self::fail('The handler accepted an input the schema would have refused.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }

        self::assertSame([], $writer->writes);
    }

    private function handler(RecordingMetaWriter $writer): MetaSetHandler
    {
        return new MetaSetHandler(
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
