<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaGetHandler;
use JOOservices\Core\Meta\MetaKeyPolicy;
use PHPUnit\Framework\TestCase;

/**
 * meta.get@v1 answers the stored value and refuses a protected key before it reads.
 */
final class MetaGetHandlerTest extends TestCase
{
    public function testItAnswersTheStoredValueForEachObjectType(): void
    {
        foreach (['post', 'term', 'user', 'comment'] as $type) {
            $reader = new RecordingMetaReader(value: 'Ada');
            $answer = $this->handler($reader)->handle([
                'object_type' => $type,
                'object_id' => '12',
                'key' => 'joos_note',
            ]);

            self::assertSame(
                ['object_type' => $type, 'object_id' => 12, 'key' => 'joos_note', 'value' => 'Ada'],
                $answer,
            );
            self::assertSame([[$type, 12, 'joos_note']], $reader->calls);
        }
    }

    public function testAMissingKeyAnswersNull(): void
    {
        $answer = $this->handler(new RecordingMetaReader(value: null))->handle([
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
        ]);

        self::assertSame(
            ['object_type' => 'post', 'object_id' => 4, 'key' => 'joos_note', 'value' => null],
            $answer,
        );
    }

    public function testACredentialIsNeverReadBack(): void
    {
        $secret = 'Bearer abc.def';
        $answer = $this->handler(new RecordingMetaReader(value: $secret))->handle([
            'object_type' => 'post',
            'object_id' => 4,
            'key' => 'joos_note',
        ]);

        self::assertIsArray($answer);
        self::assertSame(Redactor::PLACEHOLDER, $answer['value']);
        self::assertStringNotContainsString($secret, (string) json_encode($answer));
    }

    public function testAProtectedKeyIsRefusedBeforeAnythingIsRead(): void
    {
        $reader = new RecordingMetaReader(protected: true, value: 'secret');
        $handler = $this->handler($reader, allows: false);

        try {
            $handler->handle(['object_type' => 'post', 'object_id' => 4, 'key' => '_joos_hidden']);
            self::fail('The handler read a protected key the actor may not use.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.meta.protected', $refusal->problemCode());
        }

        self::assertSame(0, $reader->reads);
    }

    public function testAnInputTheSchemaWouldHaveRefusedNeverReachesTheReader(): void
    {
        $reader = new RecordingMetaReader();
        $handler = $this->handler($reader);

        foreach ([['object_type' => 'blog', 'object_id' => 4, 'key' => 'joos_note'], 'post', null] as $input) {
            try {
                $handler->handle($input);
                self::fail('The handler accepted an input the schema would have refused.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }

        self::assertSame(0, $reader->checks);
        self::assertSame(0, $reader->reads);
    }

    private function handler(RecordingMetaReader $reader, bool $allows = true): MetaGetHandler
    {
        return new MetaGetHandler(
            new MetaKeyPolicy($reader, new RecordingActorResolver(), new RecordingPolicyAuthority($allows)),
            $reader,
            new Redactor(),
        );
    }
}
