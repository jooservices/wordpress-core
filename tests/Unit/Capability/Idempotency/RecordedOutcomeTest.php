<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Idempotency;

use JOOservices\Core\Capability\Idempotency\RecordedOutcome;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Error\FieldError;
use PHPUnit\Framework\TestCase;

/**
 * What a retry is answered with, after a round trip through the row it was stored in.
 */
final class RecordedOutcomeTest extends TestCase
{
    public function testASuccessComesBackAsTheSuccessItWas(): void
    {
        $outcome = RecordedOutcome::fromJson(
            RecordedOutcome::of(PipelineResponse::success(['role' => 'editor']))->toJson(),
        );

        self::assertInstanceOf(RecordedOutcome::class, $outcome);
        self::assertSame(200, $outcome->status());

        $response = $outcome->toResponse();

        // What a caller sees is the document, so that is what is compared: a map comes
        // back as a map whether it was written from an array or from an object.
        self::assertSame('{"role":"editor"}', json_encode($response->body));
        self::assertNull($response->problemCode);
    }

    public function testAnEmptyMapDoesNotComeBackAsAnEmptyList(): void
    {
        // A capability whose output schema asks for an object answers "{}" for nothing at
        // all. A record that read it back as "[]" would make the replay answer a shape
        // the contract refuses.
        $first = PipelineResponse::success(['slug' => 'editor', 'capabilities' => (object) []]);

        $replayed = RecordedOutcome::fromJson(RecordedOutcome::of($first)->toJson());

        self::assertInstanceOf(RecordedOutcome::class, $replayed);
        self::assertSame(
            '{"slug":"editor","capabilities":{}}',
            json_encode($replayed->toResponse()->body),
        );
    }

    public function testAListComesBackAsAList(): void
    {
        $first = PipelineResponse::success(['roles' => ['editor', 'author']]);

        $replayed = RecordedOutcome::fromJson(RecordedOutcome::of($first)->toJson());

        self::assertInstanceOf(RecordedOutcome::class, $replayed);
        self::assertSame('{"roles":["editor","author"]}', json_encode($replayed->toResponse()->body));
    }

    public function testARefusalComesBackWithItsCodeStatusAndFields(): void
    {
        $recorded = RecordedOutcome::of(PipelineResponse::refusal('joos.validation_failed', [
            new FieldError('/role', 'invalid', 'Unknown role.'),
        ]));

        $outcome = RecordedOutcome::fromJson($recorded->toJson());

        self::assertInstanceOf(RecordedOutcome::class, $outcome);
        self::assertSame(422, $outcome->status());

        $response = $outcome->toResponse();

        self::assertSame('joos.validation_failed', $response->problemCode);
        self::assertSame('/role', $response->fieldErrors[0]->path());
        self::assertSame('invalid', $response->fieldErrors[0]->code());
        self::assertSame('Unknown role.', $response->fieldErrors[0]->message());
    }

    public function testTheRequestIdAndTheEtagAreNotPartOfWhatIsReplayed(): void
    {
        // The id identifies the attempt running now, and an ETag describes state as it
        // was read: neither is a later attempt's to claim.
        $first = PipelineResponse::success(['role' => 'editor'])->identifiedBy('request-1')->withEtag('"abc"');

        $replayed = RecordedOutcome::of($first)->toResponse();

        self::assertNotSame('request-1', $replayed->requestId);
        self::assertNull($replayed->etag);
    }

    public function testARecordThatIsNotTheEnvelopeIsNoOutcome(): void
    {
        self::assertNull(RecordedOutcome::fromJson('not json at all'));
        self::assertNull(RecordedOutcome::fromJson('"a string"'));
        self::assertNull(RecordedOutcome::fromJson('{"problem":"joos.internal"}'));
        self::assertNull(RecordedOutcome::fromJson('{"body":null,"problem":7}'));
    }

    public function testAFieldThatIsNotAFieldIsLeftOut(): void
    {
        $outcome = RecordedOutcome::fromJson(
            '{"body":null,"problem":"joos.validation_failed","fields":[["/role"],"no",[7]]}',
        );

        self::assertInstanceOf(RecordedOutcome::class, $outcome);
        self::assertCount(1, $outcome->fieldErrors);
        self::assertSame('/role', $outcome->fieldErrors[0]->path());
        self::assertSame('invalid', $outcome->fieldErrors[0]->code());
        self::assertSame('', $outcome->fieldErrors[0]->message());
    }

    public function testARecordWithNoFieldsAtAllIsARefusalWithoutFields(): void
    {
        $outcome = RecordedOutcome::fromJson('{"body":null,"problem":"joos.not_found"}');

        self::assertInstanceOf(RecordedOutcome::class, $outcome);
        self::assertSame([], $outcome->fieldErrors);
        self::assertSame(404, $outcome->status());
    }

    public function testFieldsThatAreNotAListAreNoFields(): void
    {
        $outcome = RecordedOutcome::fromJson('{"body":null,"problem":"joos.not_found","fields":"none"}');

        self::assertInstanceOf(RecordedOutcome::class, $outcome);
        self::assertSame([], $outcome->fieldErrors);
    }

    public function testABodyJsonCannotCarryIsRecordedAsNoEnvelopeAtAll(): void
    {
        // Nothing can be replayed from a body that could not be written, and an empty
        // record reads back as a record Core cannot use rather than as an empty answer.
        $handle = fopen('php://memory', 'rb');
        $json = (new RecordedOutcome(['stream' => $handle], null))->toJson();

        if (is_resource($handle)) {
            fclose($handle);
        }

        self::assertSame('', $json);
        self::assertNull(RecordedOutcome::fromJson($json));
    }
}
